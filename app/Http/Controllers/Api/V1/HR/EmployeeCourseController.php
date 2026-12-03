<?php

namespace App\Http\Controllers\Api\V1\HR;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\HR\UpdateEmployeeCoursesRequest;
use App\Http\Resources\V1\HR\EmployeeCourseResource;
use App\Models\Course;
use App\Models\Employee;
use App\Services\HR\EmployeeService;
use Illuminate\Http\JsonResponse;

/**
 * The courses an employee is the default instructor of (courses.instructor_id).
 */
class EmployeeCourseController extends ApiController
{
    public function __construct(private readonly EmployeeService $employees) {}

    /** GET /employees/{employee}/courses (employees.view) */
    public function index(Employee $employee): JsonResponse
    {
        $this->authorize('view', $employee);

        return $this->success($this->employees->courses($employee)->toBase()->map(fn (Course $course) => new EmployeeCourseResource($course)));
    }

    /** PUT /employees/{employee}/courses {course_ids: []} (employees.edit + courses.edit) */
    public function update(UpdateEmployeeCoursesRequest $request, Employee $employee): JsonResponse
    {
        $this->authorize('assignCourses', $employee);

        $courses = $this->employees->syncCourses($employee, $request->courseIds());

        return $this->success(
            $courses->toBase()->map(fn (Course $course) => new EmployeeCourseResource($course)),
            'Instructor courses updated successfully.',
        );
    }
}
