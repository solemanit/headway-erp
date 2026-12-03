<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Models\Designation;

/**
 * PUT|PATCH /api/v1/designations/{designation} — only the fields sent are changed.
 */
class UpdateDesignationRequest extends StoreDesignationRequest
{
    /** Moving to another department re-validates the (unchanged) name's uniqueness there. */
    protected function prepareForValidation(): void
    {
        $designation = $this->route('designation');
        if ($designation instanceof Designation && $this->has('department_id') && ! $this->has('name')) {
            $this->merge(['name' => $designation->name]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['department_id'] = ['sometimes', ...$rules['department_id']];
        $rules['name'] = ['sometimes', ...$rules['name']];

        return $rules;
    }

    /** @return array<string, mixed> */
    public function designationData(): array
    {
        $data = parent::designationData();
        if (array_key_exists('is_active', $data) && $data['is_active'] === null) {
            unset($data['is_active']);
        }

        return $data;
    }
}
