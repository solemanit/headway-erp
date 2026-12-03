<?php

namespace App\Http\Requests\Api\V1\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/promotions — ?search= (code, name)&filter[is_active]=0|1&filter[course_id]=
 *   &filter[valid_on]=Y-m-d (active, within its dates and with uses left on that day)
 *   &sort=code|name|discount_value|starts_at|ends_at|used_count|created_at&per_page=
 */
class IndexPromotionsRequest extends FormRequest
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
            'filter.is_active' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'filter.course_id' => ['nullable', 'integer', 'min:1'],
            'filter.valid_on' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'filter.is_active' => 'active filter',
            'filter.course_id' => 'course filter',
            'filter.valid_on' => 'valid on filter',
        ];
    }

    public function search(): ?string
    {
        $search = trim($this->string('search')->toString());

        return $search === '' ? null : $search;
    }
}
