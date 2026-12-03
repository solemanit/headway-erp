<?php

namespace App\Http\Requests\Api\V1\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/accounting-periods/generate {start_year} — the calendar year in
 * which the fiscal year starts (e.g. 2026 → Jul 2026 – Jun 2027 with a July start).
 */
class GenerateAccountingPeriodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'start_year' => ['required', 'integer', 'between:2000,2100'],
        ];
    }
}
