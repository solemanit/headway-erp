<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Models\Designation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * POST /api/v1/designations. The name is unique within its department
 * (deleted designations included, matching the database constraint).
 */
class StoreDesignationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:100', $this->uniqueNameRule()],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'This department already has a designation with this name.',
        ];
    }

    /** @return array<string, mixed> */
    public function designationData(): array
    {
        $data = $this->validated();
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $data['is_active'] = (bool) $data['is_active'];
        }
        if (array_key_exists('department_id', $data)) {
            $data['department_id'] = (int) $data['department_id'];
        }

        return $data;
    }

    /** The department the designation will belong to (submitted, or the current one on update). */
    protected function targetDepartmentId(): mixed
    {
        if ($this->has('department_id')) {
            return $this->input('department_id');
        }

        $designation = $this->route('designation');

        return $designation instanceof Designation ? $designation->department_id : null;
    }

    protected function uniqueNameRule(): Unique
    {
        $departmentId = $this->targetDepartmentId();
        $rule = Rule::unique('designations', 'name')->where(
            fn ($query) => is_numeric($departmentId)
                ? $query->where('department_id', (int) $departmentId)
                : $query->whereNull('department_id'),
        );

        $designation = $this->route('designation');

        return $designation instanceof Designation ? $rule->ignore($designation->getKey()) : $rule;
    }
}
