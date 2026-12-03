<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\PeriodStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/accounting-periods — filter[fiscal_year]=2026-2027, filter[status]=open|closed,
 * sort=start_date|name|fiscal_year|status (default -start_date), per_page.
 */
class IndexAccountingPeriodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filter' => ['nullable', 'array'],
            'filter.fiscal_year' => ['nullable', 'string', 'max:20'],
            'filter.status' => ['nullable', 'string', Rule::in(PeriodStatus::values())],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
