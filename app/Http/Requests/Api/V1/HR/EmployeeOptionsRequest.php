<?php

namespace App\Http\Requests\Api\V1\HR;

use Illuminate\Foundation\Http\FormRequest;

/** GET /api/v1/employees/options?search=&instructors_only=1 */
class EmployeeOptionsRequest extends FormRequest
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
            'instructors_only' => ['nullable', 'in:0,1,true,false'],
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }

    public function instructorsOnly(): bool
    {
        return filter_var($this->input('instructors_only', false), FILTER_VALIDATE_BOOLEAN);
    }
}
