<?php

namespace App\Services\Academic;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseModule;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use App\Services\Files\FileStorageService;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Course catalogue (courses.*): listing, CRUD with a public thumbnail,
 * duplication and the draft/active/inactive/archived life cycle.
 *
 * Thumbnails live on the public disk under courses/thumbnails. A new file is
 * stored before the database write and removed again if the write fails; a
 * replaced or removed file is deleted only after the transaction commits.
 */
class CourseService
{
    public const string THUMBNAIL_DIRECTORY = 'courses/thumbnails';

    public const int CODE_MAX_LENGTH = 30;

    public const int NAME_MAX_LENGTH = 200;

    /** Relations eager-loaded for lists when the request does not ask for specific ?include= relations. */
    private const array LIST_RELATIONS = ['category:id,name,slug', 'instructor:id,employee_code,name', 'coordinator:id,employee_code,name'];

    public function __construct(
        private readonly FileStorageService $files,
        private readonly FilesystemFactory $filesystem,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The filtered/sorted course query shared by the list and the export.
     * Filters: status, course_category_id, instructor_id, coordinator_id,
     * is_discount_eligible, start_date_from, start_date_to; ?search= (code, name).
     *
     * @return QueryBuilder<Course>
     */
    public function query(Request $request, ?string $search): QueryBuilder
    {
        $query = Course::query();
        $this->withListCounts($query);

        if (! $request->query->has('include')) {
            $query->with(self::LIST_RELATIONS);
        }

        return QueryBuilder::for($query, $request)
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::exact('course_category_id'),
                AllowedFilter::exact('instructor_id'),
                AllowedFilter::exact('coordinator_id'),
                AllowedFilter::callback('is_discount_eligible', function (Builder $query, mixed $value): void {
                    $query->where('is_discount_eligible', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
                AllowedFilter::callback('start_date_from', function (Builder $query, mixed $value): void {
                    $query->where('start_date', '>=', (string) $value);
                }),
                AllowedFilter::callback('start_date_to', function (Builder $query, mixed $value): void {
                    $query->where('start_date', '<=', (string) $value);
                }),
            )
            ->allowedIncludes('category', 'instructor', 'coordinator')
            ->allowedSorts('code', 'name', 'regular_fee', 'start_date', 'created_at')
            ->defaultSort('code')
            ->search($search);
    }

    /** @return LengthAwarePaginator<int, Course> */
    public function paginate(Request $request, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($request, $search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /** XLSX or PDF download of the filtered course list (same search, filters and sorts as the list). */
    public function export(Request $request, ?string $search, string $format): Response
    {
        $courses = $this->query($request, $search)
            ->with(self::LIST_RELATIONS)
            ->limit(ExportResponder::maxRows($format) + 1)
            ->get();

        $rows = $courses->map(fn (Course $course): array => [
            'code' => $course->code,
            'name' => $course->name,
            'category' => $course->category?->name,
            'instructor' => $course->instructor?->name,
            'duration' => $course->duration.' '.$course->duration_unit->label(),
            'regular_fee' => $course->regular_fee,
            'status' => $course->status->label(),
            'start_date' => $course->start_date?->toDateString(),
            'is_discount_eligible' => $course->is_discount_eligible ? 'Yes' : 'No',
            'active_enrollments' => (int) $course->getAttribute('active_enrollments_count'),
            'enrollments' => (int) $course->getAttribute('enrollments_count'),
        ]);

        return ExportResponder::download($format, 'Courses', [
            ['key' => 'code', 'label' => 'Code'],
            ['key' => 'name', 'label' => 'Course'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'instructor', 'label' => 'Instructor'],
            ['key' => 'duration', 'label' => 'Duration'],
            ['key' => 'regular_fee', 'label' => 'Regular Fee', 'format' => 'money'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'start_date', 'label' => 'Start Date', 'format' => 'date'],
            ['key' => 'is_discount_eligible', 'label' => 'Discount Eligible'],
            ['key' => 'active_enrollments', 'label' => 'Active Enrollments', 'format' => 'number'],
            ['key' => 'enrollments', 'label' => 'Total Enrollments', 'format' => 'number'],
        ], $rows, [
            'filters' => $this->appliedFilters($request, $search),
            'summary' => [
                ['label' => 'Courses', 'value' => $rows->count(), 'format' => 'number', 'emphasis' => true],
            ],
        ]);
    }

    /**
     * Active courses for select boxes (max 50).
     *
     * @return Collection<int, Course>
     */
    public function options(?string $search): Collection
    {
        return Course::query()
            ->active()
            ->search($search)
            ->orderBy('code')
            ->limit(50)
            ->get(['id', 'code', 'name', 'regular_fee', 'is_discount_eligible', 'duration', 'duration_unit']);
    }

    /** Category, staff, modules (in order) and counts for the detail page. */
    public function loadDetail(Course $course): Course
    {
        $course->load([
            'category:id,name,slug',
            'instructor:id,employee_code,name',
            'coordinator:id,employee_code,name',
            'modules' => fn (HasMany $query) => $query->withCount('documents')->orderBy('sort_order')->orderBy('id'),
        ]);

        $course->loadCount([
            'enrollments',
            'enrollments as active_enrollments_count' => fn (Builder $query) => $query->where('status', EnrollmentStatus::Active->value),
            'batches',
            'documents',
            'modules',
        ]);

        return $course;
    }

    /**
     * @param  array<string, mixed>  $data  validated course attributes (see CourseRequest::courseData())
     */
    public function create(array $data, ?UploadedFile $thumbnail): Course
    {
        $stored = $thumbnail !== null ? $this->storeThumbnail($thumbnail) : null;

        try {
            $course = DB::transaction(fn (): Course => Course::create([
                ...$data,
                'status' => $data['status'] ?? CourseStatus::Draft->value,
                'thumbnail_path' => $stored,
            ]), 3);
        } catch (Throwable $e) {
            $this->deleteThumbnail($stored);

            throw $e;
        }

        return $this->loadDetail($course);
    }

    /**
     * Updates the course details. A new thumbnail replaces the current one;
     * $removeThumbnail clears it. The status changes only through activate(),
     * deactivate() and archive().
     *
     * @param  array<string, mixed>  $data  validated course attributes (see CourseRequest::courseData())
     */
    public function update(Course $course, array $data, ?UploadedFile $thumbnail, bool $removeThumbnail): Course
    {
        $stored = $thumbnail !== null ? $this->storeThumbnail($thumbnail) : null;
        unset($data['status']);

        try {
            DB::transaction(function () use ($course, $data, $stored, $removeThumbnail): void {
                $oldThumbnail = $course->thumbnail_path;

                if ($stored !== null) {
                    $data['thumbnail_path'] = $stored;
                } elseif ($removeThumbnail) {
                    $data['thumbnail_path'] = null;
                }

                $course->fill($data)->save();

                if (array_key_exists('thumbnail_path', $data) && filled($oldThumbnail) && $oldThumbnail !== $data['thumbnail_path']) {
                    DB::afterCommit(fn () => $this->deleteThumbnail($oldThumbnail));
                }
            }, 3);
        } catch (Throwable $e) {
            $this->deleteThumbnail($stored);

            throw $e;
        }

        return $this->loadDetail($course->refresh());
    }

    /**
     * Soft delete. Refused when students have enrolled (archive the course
     * instead) or when batches still exist for it.
     */
    public function delete(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $enrollments = $course->enrollments()->count();
            if ($enrollments > 0) {
                throw new BusinessRuleException(
                    "This course has {$enrollments} ".Str::plural('enrollment', $enrollments).' and cannot be deleted. Archive the course instead.',
                    409,
                    [],
                    'course_has_enrollments',
                );
            }

            $batches = $course->batches()->count();
            if ($batches > 0) {
                throw new BusinessRuleException(
                    "This course has {$batches} ".Str::plural('batch', $batches).'. Delete the batches first or archive the course instead.',
                    409,
                    [],
                    'course_has_batches',
                );
            }

            $course->delete();
        });
    }

    /**
     * Copies the course details and modules into a new draft course:
     * code "{CODE}-COPY" (then "-COPY-2", "-COPY-3", …), name "{name} (Copy)",
     * a copy of the thumbnail file; no documents, batches or enrollments.
     */
    public function duplicate(Course $source): Course
    {
        $thumbnail = $this->copyThumbnail($source->thumbnail_path);

        try {
            $copy = DB::transaction(function () use ($source, $thumbnail): Course {
                $copy = Course::create([
                    'code' => $this->duplicateCode($source->code),
                    'name' => $this->duplicateName($source->name),
                    'course_category_id' => $source->course_category_id,
                    'description' => $source->description,
                    'duration' => $source->duration,
                    'duration_unit' => $source->duration_unit,
                    'regular_fee' => $source->regular_fee,
                    'is_discount_eligible' => $source->is_discount_eligible,
                    'thumbnail_path' => $thumbnail,
                    'status' => CourseStatus::Draft,
                    'start_date' => $source->start_date?->toDateString(),
                    'end_date' => $source->end_date?->toDateString(),
                    'coordinator_id' => $source->coordinator_id,
                    'instructor_id' => $source->instructor_id,
                    'archived_at' => null,
                ]);

                $modules = $source->modules()->orderBy('sort_order')->orderBy('id')->get();
                foreach ($modules->values() as $index => $module) {
                    /** @var CourseModule $module */
                    $copy->modules()->create([
                        'title' => $module->title,
                        'description' => $module->description,
                        'sort_order' => $index + 1,
                        'duration_hours' => $module->duration_hours,
                    ]);
                }

                $this->audit->log('course.duplicated', $copy, [], ['code' => $copy->code, 'name' => $copy->name], [
                    'source_course_id' => $source->getKey(),
                    'source_code' => $source->code,
                    'modules_copied' => $modules->count(),
                ]);

                return $copy;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->deleteThumbnail($thumbnail);

            throw new BusinessRuleException(
                'Another copy of this course was created at the same time. Please try again.',
                409,
                [],
                'course_code_conflict',
            );
        } catch (Throwable $e) {
            $this->deleteThumbnail($thumbnail);

            throw $e;
        }

        return $this->loadDetail($copy);
    }

    /** draft | inactive | archived → active (clears archived_at). */
    public function activate(Course $course): Course
    {
        return $this->transition($course, CourseStatus::Active, 'course.activated', function (CourseStatus $from): void {
            if ($from === CourseStatus::Active) {
                throw new BusinessRuleException('This course is already active.', 409, [], 'invalid_status_transition');
            }
        });
    }

    /** active → inactive. */
    public function deactivate(Course $course): Course
    {
        return $this->transition($course, CourseStatus::Inactive, 'course.deactivated', function (CourseStatus $from): void {
            if ($from !== CourseStatus::Active) {
                throw new BusinessRuleException(
                    "Only active courses can be deactivated. This course is {$from->label()}.",
                    409,
                    [],
                    'invalid_status_transition',
                );
            }
        });
    }

    /** Any status except archived → archived (archived_at = now). */
    public function archive(Course $course): Course
    {
        return $this->transition($course, CourseStatus::Archived, 'course.archived', function (CourseStatus $from): void {
            if ($from === CourseStatus::Archived) {
                throw new BusinessRuleException('This course is already archived.', 409, [], 'invalid_status_transition');
            }
        });
    }

    /** Unique copy code "{CODE}-COPY", "{CODE}-COPY-2", … within 30 characters (soft-deleted codes included). */
    public function duplicateCode(string $code): string
    {
        for ($attempt = 1; ; $attempt++) {
            $suffix = $attempt === 1 ? '-COPY' : '-COPY-'.$attempt;
            $candidate = rtrim(mb_substr($code, 0, self::CODE_MAX_LENGTH - strlen($suffix)), '-').$suffix;

            if (! Course::withTrashed()->where('code', $candidate)->exists()) {
                return $candidate;
            }
        }
    }

    private function duplicateName(string $name): string
    {
        $suffix = ' (Copy)';

        return rtrim(mb_substr($name, 0, self::NAME_MAX_LENGTH - mb_strlen($suffix))).$suffix;
    }

    /**
     * Locks the course, re-checks its status and applies the transition.
     *
     * @param  callable(CourseStatus): void  $guard  throws when the transition is not allowed
     */
    private function transition(Course $course, CourseStatus $to, string $event, callable $guard): Course
    {
        DB::transaction(function () use ($course, $to, $event, $guard): void {
            /** @var Course $locked */
            $locked = Course::query()->whereKey($course->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $guard($from);

            $old = ['status' => $from->value, 'archived_at' => $locked->archived_at?->toIso8601String()];

            $locked->forceFill([
                'status' => $to,
                'archived_at' => $to === CourseStatus::Archived ? now() : null,
                'updated_by' => Auth::id() ?? $locked->updated_by,
            ])->saveQuietly();

            $this->audit->log($event, $locked, $old, [
                'status' => $to->value,
                'archived_at' => $locked->archived_at?->toIso8601String(),
            ]);
        }, 3);

        return $this->loadDetail($course->refresh());
    }

    /**
     * Human-readable description of the applied list filters (export header).
     *
     * @return array<string, string>
     */
    private function appliedFilters(Request $request, ?string $search): array
    {
        $filters = (array) $request->query('filter', []);
        $value = fn (string $key): ?string => isset($filters[$key]) && is_scalar($filters[$key]) && trim((string) $filters[$key]) !== ''
            ? trim((string) $filters[$key])
            : null;
        $dateFormat = (string) setting('date_format', 'd M Y');
        $applied = [];

        if (($status = $value('status')) !== null) {
            $applied['Status'] = CourseStatus::tryFrom($status)?->label() ?? $status;
        }
        if (($categoryId = $value('course_category_id')) !== null) {
            $applied['Category'] = (string) (CourseCategory::withTrashed()->whereKey((int) $categoryId)->value('name') ?? '#'.$categoryId);
        }
        if (($instructorId = $value('instructor_id')) !== null) {
            $applied['Instructor'] = (string) (Employee::withTrashed()->whereKey((int) $instructorId)->value('name') ?? '#'.$instructorId);
        }
        if (($coordinatorId = $value('coordinator_id')) !== null) {
            $applied['Coordinator'] = (string) (Employee::withTrashed()->whereKey((int) $coordinatorId)->value('name') ?? '#'.$coordinatorId);
        }
        if (($eligible = $value('is_discount_eligible')) !== null) {
            $applied['Discount eligible'] = filter_var($eligible, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No';
        }
        if (($from = $value('start_date_from')) !== null) {
            $applied['Starting from'] = CarbonImmutable::parse($from)->format($dateFormat);
        }
        if (($to = $value('start_date_to')) !== null) {
            $applied['Starting until'] = CarbonImmutable::parse($to)->format($dateFormat);
        }
        if (filled($search)) {
            $applied['Search'] = (string) $search;
        }

        return $applied;
    }

    /** @param  Builder<Course>  $query */
    private function withListCounts(Builder $query): void
    {
        $query->withCount([
            'enrollments',
            'enrollments as active_enrollments_count' => fn (Builder $q) => $q->where('status', EnrollmentStatus::Active->value),
            'batches',
            'documents',
        ]);
    }

    private function storeThumbnail(UploadedFile $file): string
    {
        return $this->files->store($file, self::THUMBNAIL_DIRECTORY, FileStorageService::PUBLIC_DISK)['path'];
    }

    private function deleteThumbnail(?string $path): void
    {
        $this->files->delete($path, FileStorageService::PUBLIC_DISK);
    }

    /** Copies a thumbnail file under a new random name; null when there is nothing to copy. */
    private function copyThumbnail(?string $path): ?string
    {
        if (! $this->files->exists($path, FileStorageService::PUBLIC_DISK)) {
            return null;
        }

        $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));
        $target = self::THUMBNAIL_DIRECTORY.'/'.Str::random(40).($extension !== '' ? '.'.$extension : '');

        return $this->filesystem->disk(FileStorageService::PUBLIC_DISK)->copy((string) $path, $target) ? $target : null;
    }
}
