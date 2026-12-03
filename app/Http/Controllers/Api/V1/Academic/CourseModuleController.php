<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\ReorderCourseModulesRequest;
use App\Http\Requests\Api\V1\Academic\StoreCourseModuleRequest;
use App\Http\Requests\Api\V1\Academic\UpdateCourseModuleRequest;
use App\Http\Resources\V1\Academic\CourseModuleResource;
use App\Models\Course;
use App\Models\CourseModule;
use App\Services\Academic\CourseModuleService;
use Illuminate\Http\JsonResponse;

/**
 * Modules of a course: reading needs courses.view, changing them courses.edit
 * (CoursePolicy view / update). {module} is scoped to {course}.
 */
class CourseModuleController extends ApiController
{
    public function __construct(private readonly CourseModuleService $modules) {}

    /** GET /courses/{course}/modules — ordered by sort_order. */
    public function index(Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        return $this->success(CourseModuleResource::collection($this->modules->list($course)));
    }

    /** POST /courses/{course}/modules — appended as the last module. */
    public function store(StoreCourseModuleRequest $request, Course $course): JsonResponse
    {
        $this->authorize('update', $course);

        $module = $this->modules->create($course, $request->moduleData());

        return $this->created(new CourseModuleResource($module), 'Module added successfully.');
    }

    /** GET /courses/{course}/modules/{module} */
    public function show(Course $course, CourseModule $module): JsonResponse
    {
        $this->authorize('view', $course);

        return $this->success(new CourseModuleResource($module->loadCount('documents')));
    }

    /** PUT /courses/{course}/modules/{module} */
    public function update(UpdateCourseModuleRequest $request, Course $course, CourseModule $module): JsonResponse
    {
        $this->authorize('update', $course);

        $module = $this->modules->update($module, $request->moduleData());

        return $this->success(new CourseModuleResource($module), 'Module updated successfully.');
    }

    /** DELETE /courses/{course}/modules/{module} — its documents stay on the course without a module. */
    public function destroy(Course $course, CourseModule $module): JsonResponse
    {
        $this->authorize('update', $course);

        $this->modules->delete($module);

        return $this->message('Module deleted.');
    }

    /** POST /courses/{course}/modules/reorder — {ids: [...]} every module id of the course in the new order. */
    public function reorder(ReorderCourseModulesRequest $request, Course $course): JsonResponse
    {
        $this->authorize('update', $course);

        $modules = $this->modules->reorder($course, $request->ids());

        return $this->success(CourseModuleResource::collection($modules), 'Modules reordered successfully.');
    }
}
