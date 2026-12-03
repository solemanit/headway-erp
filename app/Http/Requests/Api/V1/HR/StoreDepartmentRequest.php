<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * POST /api/v1/departments. Names and codes are unique among all departments,
 * deleted ones included (they keep their names).
 */
class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueRule('name')],
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9\-_]*$/', $this->uniqueRule('code')],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'This name is already used by another department.',
            'code.unique' => 'This code is already used by another department.',
            'code.regex' => 'The code may only contain letters, numbers, dashes and underscores.',
        ];
    }

    /** @return array<string, mixed> */
    public function departmentData(): array
    {
        $data = $this->validated();
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        return $data;
    }

    protected function uniqueRule(string $column): Unique
    {
        $rule = Rule::unique('departments', $column);
        $department = $this->route('department');

        return $department instanceof Department ? $rule->ignore($department->getKey()) : $rule;
    }
}
