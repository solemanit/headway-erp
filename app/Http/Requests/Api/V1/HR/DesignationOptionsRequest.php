<?php

namespace App\Http\Requests\Api\V1\HR;

use Illuminate\Foundation\Http\FormRequest;

/** GET /api/v1/designations/options?search=&department_id= */
class DesignationOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }

    public function departmentId(): ?int
    {
        return $this->filled('department_id') ? $this->integer('department_id') : null;
    }
}
