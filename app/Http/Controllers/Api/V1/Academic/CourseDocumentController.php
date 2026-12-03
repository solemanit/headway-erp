<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\IndexCourseDocumentsRequest;
use App\Http\Requests\Api\V1\Academic\ReplaceCourseDocumentRequest;
use App\Http\Requests\Api\V1\Academic\StoreCourseDocumentsRequest;
use App\Http\Requests\Api\V1\Academic\UpdateCourseDocumentRequest;
use App\Http\Resources\V1\Academic\CourseDocumentResource;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\User;
use App\Services\Academic\CourseDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Private course documents (course_documents.*; instructor data scoping in
 * CourseDocumentPolicy). Documents of a deleted course are not served.
 */
class CourseDocumentController extends ApiController
{
    public function __construct(private readonly CourseDocumentService $documents) {}

    /** GET /courses/{course}/documents?search=&filter[course_module_id]=&sort=&per_page= */
    public function index(IndexCourseDocumentsRequest $request, Course $course): JsonResponse
    {
        $this->authorize('viewAny', [CourseDocument::class, $course]);

        $documents = $this->documents->paginate($course, $request, $request->search(), $this->perPage());

        return $this->paginated(CourseDocumentResource::collection($documents));
    }

    /** POST /courses/{course}/documents — multipart files[] (1–10), titles[], description, course_module_id */
    public function store(StoreCourseDocumentsRequest $request, Course $course): JsonResponse
    {
        $this->authorize('create', [CourseDocument::class, $course]);

        $documents = $this->documents->upload(
            $course,
            $request->uploads(),
            $request->titles(),
            $request->description(),
            $request->moduleId(),
            $this->actor($request),
        );

        $count = $documents->count();

        return $this->created(
            CourseDocumentResource::collection($documents),
            $count === 1 ? 'Document uploaded successfully.' : "{$count} ".Str::plural('document', $count).' uploaded successfully.',
        );
    }

    /** GET /course-documents/{document}/download — attachment named after the original file. */
    public function download(CourseDocument $document): StreamedResponse
    {
        $document = $this->available($document);
        $this->authorize('view', $document);

        return $this->documents->download($document);
    }

    /** GET /course-documents/{document}/preview — inline for PDFs and images, otherwise 422 preview_unsupported. */
    public function preview(CourseDocument $document): StreamedResponse
    {
        $document = $this->available($document);
        $this->authorize('view', $document);

        return $this->documents->preview($document);
    }

    /** PUT /course-documents/{document} — title, description, course_module_id. */
    public function update(UpdateCourseDocumentRequest $request, CourseDocument $document): JsonResponse
    {
        $document = $this->available($document);
        $this->authorize('update', $document);

        $document = $this->documents->update($document, $request->documentData());

        return $this->success(new CourseDocumentResource($document), 'Document updated successfully.');
    }

    /** POST /course-documents/{document}/replace — new file version (version + 1). */
    public function replace(ReplaceCourseDocumentRequest $request, CourseDocument $document): JsonResponse
    {
        $document = $this->available($document);
        $this->authorize('update', $document);

        $document = $this->documents->replace($document, $request->upload(), $this->actor($request));

        return $this->success(new CourseDocumentResource($document), 'Document replaced successfully.');
    }

    /** DELETE /course-documents/{document} — soft delete; the file is removed from storage. */
    public function destroy(CourseDocument $document): JsonResponse
    {
        $document = $this->available($document);
        $this->authorize('delete', $document);

        $this->documents->delete($document);

        return $this->message('Document deleted.');
    }

    /** Loads the document's relations; 404 when its course has been deleted. */
    private function available(CourseDocument $document): CourseDocument
    {
        $document->loadMissing(CourseDocumentService::RELATIONS);

        if ($document->course === null) {
            throw new NotFoundHttpException('Course document not found.');
        }

        return $document;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
