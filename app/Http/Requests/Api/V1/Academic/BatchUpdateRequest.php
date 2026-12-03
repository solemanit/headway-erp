<?php

namespace App\Http\Requests\Api\V1\Academic;

/**
 * PUT|PATCH /api/v1/batches/{batch} — only the fields sent are changed. The
 * status is changed through POST /batches/{batch}/status (a status sent here
 * is ignored). Dates and times are validated against the resulting values.
 */
class BatchUpdateRequest extends BatchStoreRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['status']);

        $rules['code'] = ['sometimes', 'required', ...array_values(array_filter($rules['code'], fn (mixed $rule) => $rule !== 'nullable'))];
        $rules['name'] = ['sometimes', ...$rules['name']];
        $rules['course_id'] = ['sometimes', ...$rules['course_id']];

        return $rules;
    }
}
