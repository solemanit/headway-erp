<?php

namespace App\Http\Resources\V1\HR;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A course the employee instructs (GET/PUT /employees/{employee}/courses).
 *
 * @property Course $resource
 */
class EmployeeCourseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $course = $this->resource;

        return [
            'id' => $course->id,
            'code' => $course->code,
            'name' => $course->name,
            'status' => $course->status->value,
            'status_label' => $course->status->label(),
            'instructor_id' => $course->instructor_id,
            'coordinator_id' => $course->coordinator_id,
        ];
    }
}
