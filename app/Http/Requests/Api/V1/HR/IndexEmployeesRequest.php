<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/employees — ?search=&filter[department_id]=&filter[designation_id]=
 * &filter[employment_status]=&filter[employment_type]=&filter[is_instructor]=
 * &filter[date_from]=&filter[date_to]= (joining date, Y-m-d)
 * &include=department,designation,user&sort=&per_page=
 * Sorts: name (default), employee_code, joining_date, employment_status, created_at.
 */
class IndexEmployeesRequest extends FormRequest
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
            'filter.designation_id' => ['nullable', 'integer', 'min:1'],
            'filter.employment_status' => ['nullable', 'string', Rule::in(EmploymentStatus::values())],
            'filter.employment_type' => ['nullable', 'string', Rule::in(EmploymentType::values())],
            'filter.is_instructor' => ['nullable', 'in:0,1,true,false'],
            'filter.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.date_from'],
            'include' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'filter.date_from' => 'joining date from',
            'filter.date_to' => 'joining date to',
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return (array) $this->validated('filter', []);
    }
}
