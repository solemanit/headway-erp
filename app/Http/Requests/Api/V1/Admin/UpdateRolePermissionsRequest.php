<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Services\Admin\RoleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT /api/v1/roles/{role}/permissions — replaces the role's permission set. */
class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', RoleService::guardName()),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'permissions.*.exists' => 'The permission :input does not exist.',
        ];
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values(collect((array) $this->validated('permissions', []))->map(fn (mixed $permission): string => (string) $permission)->all());
    }
}
