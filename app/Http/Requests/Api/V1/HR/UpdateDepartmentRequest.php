<?php

namespace App\Http\Requests\Api\V1\HR;

/**
 * PUT|PATCH /api/v1/departments/{department} — only the fields sent are changed.
 */
class UpdateDepartmentRequest extends StoreDepartmentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['sometimes', ...$rules['name']];

        return $rules;
    }

    /** @return array<string, mixed> */
    public function departmentData(): array
    {
        $data = parent::departmentData();
        if (array_key_exists('is_active', $data) && $data['is_active'] === null) {
            unset($data['is_active']);
        }

        return $data;
    }
}
