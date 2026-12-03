<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\ExportCoursesRequest;
use App\Http\Requests\Api\V1\Academic\IndexCoursesRequest;
use App\Http\Requests\Api\V1\Academic\StoreCourseRequest;
use App\Http\Requests\Api\V1\Academic\UpdateCourseRequest;
use App\Http\Resources\V1\Academic\CourseOptionResource;
use App\Http\Resources\V1\Academic\CourseResource;
use App\Models\Course;
use App\Services\Academic\CourseService;
use App\Services\Academic\CourseStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CourseController extends ApiController
{
    public function __construct(private readonly CourseService $courses) {}

    /**
     * GET /courses?search=&filter[status|course_category_id|instructor_id|coordinator_id|is_discount_eligible|start_date_from|start_date_to]=
     *   &sort=&include=&per_page=
     */
    public function index(IndexCoursesRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Course::class);

        $courses = $this->courses->paginate($request, $request->search(), $this->perPage());

        return $this->paginated(CourseResource::collection($courses));
    }

    /** GET /courses/options?search= — active courses only (max 50). */
    public function options(Request $request): JsonResponse
    {
        $this->authorize('options', Course::class);

        $search = $request->string('search')->trim()->limit(100, '')->toString();

        return $this->success(
            $this->courses->options($search)->toBase()->map(fn (Course $course) => new CourseOptionResource($course)),
        );
    }

    /** GET /courses/export?format=xlsx|pdf (+ the list filters) */
    public function export(ExportCoursesRequest $request): Response
    {
        $this->authorize('export', Course::class);

        return $this->courses->export($request, $request->search(), $request->exportFormat());
    }

    /** POST /courses (JSON or multipart with `thumbnail`) */
    public function store(StoreCourseRequest $request): JsonResponse
    {
        $this->authorize('create', Course::class);

        $course = $this->courses->create($request->courseData(), $request->file('thumbnail'));

        return $this->created(new CourseResource($course), 'Course created successfully.');
    }

    /** GET /courses/{course} — with category, staff, ordered modules and counts. */
    public function show(Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        return $this->success(new CourseResource($this->courses->loadDetail($course)));
    }

    /** PUT /courses/{course} (multipart: POST with _method=PUT; `thumbnail`, `remove_thumbnail=1`) */
    public function update(UpdateCourseRequest $request, Course $course): JsonResponse
    {
        $this->authorize('update', $course);

        $course = $this->courses->update($course, $request->courseData(), $request->file('thumbnail'), $request->removeThumbnail());

        return $this->success(new CourseResource($course), 'Course updated successfully.');
    }

    /** DELETE /courses/{course} — soft delete; 409 when the course has enrollments or batches. */
    public function destroy(Course $course): JsonResponse
    {
        $this->authorize('delete', $course);

        $this->courses->delete($course);

        return $this->message('Course deleted.');
    }

    /** POST /courses/{course}/duplicate — new draft copy with the modules (no documents or batches). */
    public function duplicate(Course $course): JsonResponse
    {
        $this->authorize('duplicate', $course);

        $copy = $this->courses->duplicate($course);

        return $this->created(new CourseResource($copy), 'Course duplicated successfully.');
    }

    /** POST /courses/{course}/activate — draft | inactive | archived → active. */
    public function activate(Course $course): JsonResponse
    {
        $this->authorize('changeStatus', $course);

        return $this->success(new CourseResource($this->courses->activate($course)), 'Course activated.');
    }

    /** POST /courses/{course}/deactivate — active → inactive. */
    public function deactivate(Course $course): JsonResponse
    {
        $this->authorize('changeStatus', $course);

        return $this->success(new CourseResource($this->courses->deactivate($course)), 'Course deactivated.');
    }

    /** POST /courses/{course}/archive — any status except archived → archived. */
    public function archive(Course $course): JsonResponse
    {
        $this->authorize('changeStatus', $course);

        return $this->success(new CourseResource($this->courses->archive($course)), 'Course archived.');
    }

    /** GET /courses/{course}/statistics */
    public function statistics(Course $course, CourseStatisticsService $statistics): JsonResponse
    {
        $this->authorize('view', $course);

        return $this->success($statistics->forCourse($course));
    }
}
