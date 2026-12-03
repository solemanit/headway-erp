<?php

namespace App\Http\Requests\Api\V1\Accounting;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/financial-statements/{statement} and GET /api/v1/accounting/income-summary.
 * Period statements use ?from=&to= (default: fiscal year to date), point-in-time
 * statements use ?as_of= (default today). ?format=json|pdf|xlsx (pdf needs
 * financial_reports.print, xlsx needs financial_reports.export), ?download=1
 * forces a PDF attachment.
 */
class FinancialStatementRequest extends FormRequest
{
    public const array FORMATS = ['json', 'pdf', 'xlsx'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')],
            'include_zero' => ['nullable', 'boolean'],
            'format' => ['nullable', 'string', Rule::in(self::FORMATS)],
            'download' => ['nullable', 'boolean'],
        ];
    }

    public function from(): ?string
    {
        return $this->filled('from') ? $this->string('from')->toString() : null;
    }

    public function to(): ?string
    {
        return $this->filled('to') ? $this->string('to')->toString() : null;
    }

    public function asOf(): ?string
    {
        return $this->filled('as_of') ? $this->string('as_of')->toString() : null;
    }

    public function accountId(): ?int
    {
        return $this->filled('account_id') ? $this->integer('account_id') : null;
    }

    public function studentId(): ?int
    {
        return $this->filled('student_id') ? $this->integer('student_id') : null;
    }

    public function includeZero(): bool
    {
        return $this->boolean('include_zero');
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? $this->string('format')->toString() : 'json';
    }

    public function download(): bool
    {
        return $this->boolean('download');
    }
}
