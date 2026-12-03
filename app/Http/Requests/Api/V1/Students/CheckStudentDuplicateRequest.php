<?php

namespace App\Http\Requests\Api\V1\Students;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/students/check-duplicate?phone=&email=&name=&exclude_id=
 * At least a phone or an email is needed; exclude_id skips the student being edited.
 */
class CheckStudentDuplicateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:150'],
            'exclude_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required_without' => 'Enter a phone number or an email address to check.',
            'email.required_without' => 'Enter a phone number or an email address to check.',
        ];
    }

    public function phone(): ?string
    {
        return $this->filledString('phone');
    }

    public function email(): ?string
    {
        return $this->filledString('email');
    }

    public function name(): ?string
    {
        return $this->filledString('name');
    }

    public function excludeId(): ?int
    {
        return $this->filled('exclude_id') ? $this->integer('exclude_id') : null;
    }

    private function filledString(string $key): ?string
    {
        $value = trim((string) $this->validated($key));

        return $value !== '' ? $value : null;
    }
}
