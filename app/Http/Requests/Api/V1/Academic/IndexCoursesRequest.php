<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\CourseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/courses — ?search= (code, name)
 *   &filter[status]=&filter[course_category_id]=&filter[instructor_id]=&filter[coordinator_id]=
 *   &filter[is_discount_eligible]=0|1&filter[start_date_from]=Y-m-d&filter[start_date_to]=Y-m-d
 *   &sort=code|name|regular_fee|start_date|created_at (prefix "-" for descending)
 *   &include=category,instructor,coordinator (all three by default)&per_page=
 * Unknown filters/sorts/includes are rejected by spatie/laravel-query-builder.
 */
class IndexCoursesRequest extends FormRequest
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
            'filter.status' => ['nullable', Rule::enum(CourseStatus::class)],
            'filter.course_category_id' => ['nullable', 'integer', 'min:1'],
            'filter.instructor_id' => ['nullable', 'integer', 'min:1'],
            'filter.coordinator_id' => ['nullable', 'integer', 'min:1'],
            'filter.is_discount_eligible' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'filter.start_date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.start_date_to' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', 'string', 'max:100'],
            'include' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'filter.status' => 'status filter',
            'filter.course_category_id' => 'category filter',
            'filter.instructor_id' => 'instructor filter',
            'filter.coordinator_id' => 'coordinator filter',
            'filter.is_discount_eligible' => 'discount eligibility filter',
            'filter.start_date_from' => 'start date (from) filter',
            'filter.start_date_to' => 'start date (to) filter',
        ];
    }

    /** Trimmed search term (max 100 characters), or null. */
    public function search(): ?string
    {
        $search = trim($this->string('search')->toString());

        return $search === '' ? null : $search;
    }
}
