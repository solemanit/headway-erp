<?php

namespace App\Http\Requests\Api\V1\HR;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/designations — ?search=&filter[department_id]=&filter[is_active]=&sort=&per_page=
 * Sorts: name (default), created_at, employees_count.
 */
class IndexDesignationsRequest extends FormRequest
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
            'filter' => ['nullable', 'array'],
            'filter.department_id' => ['nullable', 'integer', 'min:1'],
            'filter.is_active' => ['nullable', 'in:0,1,true,false'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
