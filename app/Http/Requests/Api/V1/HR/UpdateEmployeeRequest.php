<?php

namespace App\Http\Requests\Api\V1\HR;

/**
 * PUT|PATCH /api/v1/employees/{employee} — only the fields sent are changed
 * (sensitive fields that are not sent are left untouched). The department /
 * designation consistency is checked against the resulting values.
 */
class UpdateEmployeeRequest extends StoreEmployeeRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['sometimes', ...$rules['name']];

        return $rules;
    }
}
