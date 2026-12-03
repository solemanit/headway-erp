<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Files\FileStorageService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Private course documents (course_documents.*), stored on the "local" disk
 * under course-documents/{course_id} and served only through authorized
 * download/preview endpoints.
 *
 * File consistency: new files are written before the database transaction and
 * removed again when it fails; files that are replaced or deleted are removed
 * from disk only after the transaction has committed.
 */
class CourseDocumentService
{
    public const string DISK = 'local';

    public const int TITLE_MAX_LENGTH = 200;

    /** Relations loaded for every document returned by the API. */
    public const array RELATIONS = ['course:id,code,name,instructor_id', 'module:id,course_id,title', 'uploader:id,name'];

    public function __construct(
        private readonly FileStorageService $files,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Documents of a course. Filters: course_module_id (a module id, or "none"
     * for documents without a module); ?search= matches title and file name.
     *
     * @return LengthAwarePaginator<int, CourseDocument>
     */
    public function paginate(Course $course, Request $request, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = CourseDocument::query()
            ->where('course_id', $course->getKey())
            ->with(self::RELATIONS);

        return QueryBuilder::for($query, $request)
            ->allowedFilters(
                AllowedFilter::callback('course_module_id', function (Builder $query, mixed $value): void {
                    if ($value === 'none') {
                        $query->whereNull('course_module_id');

                        return;
                    }

                    $query->whereIn('course_module_id', array_map('intval', (array) $value));
                }),
            )
            ->allowedSorts('title', 'created_at', 'updated_at', 'size_bytes', 'version')
            ->defaultSort('-created_at', '-id')
            ->when(filled($search), function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('original_name', 'like', $like));
            })
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Stores up to 10 files for a course. Each file gets the title at the same
     * index of $titles, defaulting to its original file name without extension.
     *
     * @param  list<UploadedFile>  $uploads
     * @param  array<int, string|null>  $titles
     * @return Collection<int, CourseDocument>
     */
    public function upload(Course $course, array $uploads, array $titles, ?string $description, ?int $moduleId, User $uploader): Collection
    {
        $stored = [];

        try {
            foreach (array_values($uploads) as $index => $upload) {
                $stored[$index] = $this->files->store($upload, $this->directory($course), self::DISK);
            }

            $documents = DB::transaction(function () use ($course, $stored, $titles, $description, $moduleId, $uploader): Collection {
                $documents = new Collection;

                foreach ($stored as $index => $file) {
                    $documents->push(CourseDocument::create([
                        'course_id' => $course->getKey(),
                        'course_module_id' => $moduleId,
                        'title' => $this->titleFor($titles[$index] ?? null, $file['original_name']),
                        'description' => $description,
                        'file_path' => $file['path'],
                        'original_name' => $file['original_name'],
                        'mime_type' => $file['mime_type'],
                        'extension' => $file['extension'],
                        'size_bytes' => $file['size_bytes'],
                        'version' => 1,
                        'uploaded_by' => $uploader->getKey(),
                    ]));
                }

                return $documents;
            });
        } catch (Throwable $e) {
            foreach ($stored as $file) {
                $this->files->delete($file['path'], self::DISK);
            }

            throw $e;
        }

        return $documents->load(self::RELATIONS);
    }

    /**
     * @param  array{title: string, description: string|null, course_module_id: int|null}  $data
     */
    public function update(CourseDocument $document, array $data): CourseDocument
    {
        $document->fill($data)->save();

        return $document->load(self::RELATIONS);
    }

    /** Replaces the file: version + 1; the previous file is deleted after commit. */
    public function replace(CourseDocument $document, UploadedFile $upload, User $uploader): CourseDocument
    {
        $file = $this->files->store($upload, $this->directory($document->course_id), self::DISK);

        try {
            DB::transaction(function () use ($document, $file, $uploader): void {
                /** @var CourseDocument $locked */
                $locked = CourseDocument::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();

                $old = [
                    'original_name' => $locked->original_name,
                    'mime_type' => $locked->mime_type,
                    'size_bytes' => $locked->size_bytes,
                    'version' => $locked->version,
                ];
                $oldPath = $locked->file_path;

                $locked->fill([
                    'file_path' => $file['path'],
                    'original_name' => $file['original_name'],
                    'mime_type' => $file['mime_type'],
                    'extension' => $file['extension'],
                    'size_bytes' => $file['size_bytes'],
                    'version' => $locked->version + 1,
                    'uploaded_by' => $uploader->getKey(),
                ])->save();

                $this->audit->log('course_document.replaced', $locked, $old, [
                    'original_name' => $locked->original_name,
                    'mime_type' => $locked->mime_type,
                    'size_bytes' => $locked->size_bytes,
                    'version' => $locked->version,
                ], ['course_id' => $locked->course_id]);

                if ($oldPath !== $file['path']) {
                    DB::afterCommit(fn () => $this->files->delete($oldPath, self::DISK));
                }
            });
        } catch (Throwable $e) {
            $this->files->delete($file['path'], self::DISK);

            throw $e;
        }

        return $document->refresh()->load(self::RELATIONS);
    }

    /** Soft-deletes the record and removes the file from disk after commit. */
    public function delete(CourseDocument $document): void
    {
        DB::transaction(function () use ($document): void {
            $path = $document->file_path;

            $document->delete();

            $this->audit->log('course_document.deleted', $document, [
                'title' => $document->title,
                'original_name' => $document->original_name,
                'version' => $document->version,
            ], [], ['course_id' => $document->course_id, 'file_deleted' => true]);

            DB::afterCommit(fn () => $this->files->delete($path, self::DISK));
        });
    }

    public function download(CourseDocument $document): StreamedResponse
    {
        return $this->files->download($document->file_path, $document->original_name, self::DISK);
    }

    /** Inline preview (PDF and images only, otherwise 422 preview_unsupported). */
    public function preview(CourseDocument $document): StreamedResponse
    {
        if (! self::isPreviewable($document)) {
            throw new BusinessRuleException(
                'Preview is only available for PDF and image files. Download the file instead.',
                422,
                [],
                'preview_unsupported',
            );
        }

        return $this->files->inline($document->file_path, $document->original_name, self::DISK);
    }

    public static function isPreviewable(CourseDocument $document): bool
    {
        return in_array(strtolower($document->mime_type), FileStorageService::INLINE_MIME_TYPES, true);
    }

    /** Default title: the original file name without its extension. */
    private function titleFor(?string $title, string $originalName): string
    {
        $title = trim((string) $title);
        if ($title === '') {
            $title = trim(pathinfo($originalName, PATHINFO_FILENAME));
        }
        if ($title === '') {
            $title = $originalName;
        }

        return mb_substr($title, 0, self::TITLE_MAX_LENGTH);
    }

    private function directory(Course|int $course): string
    {
        $id = $course instanceof Course ? $course->getKey() : $course;

        return rtrim((string) config('erp.uploads.directories.course_documents', 'course-documents'), '/').'/'.$id;
    }
}
