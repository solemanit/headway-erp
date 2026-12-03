<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT /api/v1/users/{user}/roles — replaces the user's roles (an empty list removes all). */
class UpdateUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array', 'max:20'],
            'roles.*' => ['required', 'string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'roles.*.exists' => 'The selected role :input does not exist.',
        ];
    }

    /** @return list<string> */
    public function roles(): array
    {
        return array_values(collect((array) $this->validated('roles', []))->map(fn (mixed $role): string => (string) $role)->all());
    }
}
