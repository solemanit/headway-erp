<?php

namespace App\Http\Requests\Api\V1\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/batches/{batch}/students {enrollment_ids: [int]} */
class BatchAssignStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enrollment_ids' => ['required', 'array', 'min:1', 'max:200'],
            'enrollment_ids.*' => ['required', 'integer', 'distinct', Rule::exists('enrollments', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'enrollment_ids.*.exists' => 'The selected enrollment does not exist.',
        ];
    }

    /** @return list<int> */
    public function enrollmentIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('enrollment_ids')));
    }
}
