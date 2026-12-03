<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** POST /api/v1/users */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => User::normalizeEmail($this->input('email'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'password' => ['required', 'string', 'max:255', Password::defaults()],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'roles' => ['nullable', 'array', 'max:20'],
            'roles.*' => ['required', 'string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => 'The phone number may only contain digits, spaces and + - ( ) characters.',
            'roles.*.exists' => 'The selected role :input does not exist.',
        ];
    }

    /** @return list<string> */
    public function roles(): array
    {
        return array_values(collect((array) $this->validated('roles', []))->map(fn (mixed $role): string => (string) $role)->all());
    }

    /**
     * @return array{name: string, email: string, phone: string|null, password: string, status: string|null, roles: list<string>}
     */
    public function userData(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'email' => $this->string('email')->toString(),
            'phone' => $this->nullablePhone(),
            'password' => $this->string('password')->toString(),
            'status' => $this->filled('status') ? $this->string('status')->toString() : null,
            'roles' => $this->roles(),
        ];
    }

    /** Validated optional phone, null when blank. */
    private function nullablePhone(): ?string
    {
        return $this->filled('phone') ? $this->string('phone')->trim()->toString() : null;
    }
}
