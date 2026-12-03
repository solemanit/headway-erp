<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\CourseStatus;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/courses (JSON or multipart/form-data with `thumbnail`).
 * A course may start as draft (default), active or inactive; archiving is an action.
 */
class StoreCourseRequest extends CourseRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(CourseStatus::class)->only([CourseStatus::Draft, CourseStatus::Active, CourseStatus::Inactive])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.enum' => 'A new course can only be draft, active or inactive.',
        ];
    }

    /** @return array<string, mixed> */
    public function courseData(): array
    {
        return [
            ...parent::courseData(),
            'status' => $this->filled('status') ? $this->string('status')->toString() : CourseStatus::Draft->value,
        ];
    }
}
