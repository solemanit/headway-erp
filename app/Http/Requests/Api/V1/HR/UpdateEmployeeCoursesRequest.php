<?php

namespace App\Http\Requests\Api\V1\HR;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/employees/{employee}/courses {course_ids: [int]} — the complete
 * list of courses the employee should instruct (an empty list clears them all).
 */
class UpdateEmployeeCoursesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'course_ids' => ['present', 'array', 'max:200'],
            'course_ids.*' => ['required', 'integer', 'distinct', Rule::exists('courses', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'course_ids.*.exists' => 'The selected course does not exist.',
        ];
    }

    /** @return list<int> */
    public function courseIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('course_ids', [])));
    }
}
