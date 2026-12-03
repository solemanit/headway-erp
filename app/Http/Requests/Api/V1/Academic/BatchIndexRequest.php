<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\BatchStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/batches — ?search=&filter[course_id]=&filter[status]=&filter[instructor_id]=
 * &filter[date_from]=&filter[date_to]= (start date, Y-m-d)&sort=&per_page=
 * Sorts: start_date (default -start_date), code, name, end_date, status, capacity,
 * created_at, active_enrollments_count.
 */
class BatchIndexRequest extends FormRequest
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
            'filter.course_id' => ['nullable', 'integer', 'min:1'],
            'filter.status' => ['nullable', 'string', Rule::in(BatchStatus::values())],
            'filter.instructor_id' => ['nullable', 'integer', 'min:1'],
            'filter.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.date_from'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'filter.date_from' => 'start date from',
            'filter.date_to' => 'start date to',
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }
}
