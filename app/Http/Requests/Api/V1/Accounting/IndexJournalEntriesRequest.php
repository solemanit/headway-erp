<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/journal-entries — ?search= (voucher no, reference, narration),
 * filter[voucher_type], filter[status], filter[accounting_period_id],
 * filter[is_system], filter[date_from], filter[date_to], filter[account_id],
 * filter[student_id], sort=entry_date|voucher_no|created_at|total_debit|id, per_page.
 */
class IndexJournalEntriesRequest extends FormRequest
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
            'filter.voucher_type' => ['nullable', 'string', Rule::in(VoucherType::values())],
            'filter.status' => ['nullable', 'string', Rule::in(JournalStatus::values())],
            'filter.accounting_period_id' => ['nullable', 'integer', 'min:1'],
            'filter.is_system' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'filter.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.date_from'],
            'filter.account_id' => ['nullable', 'integer', 'min:1'],
            'filter.student_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function search(): ?string
    {
        return $this->filled('search') ? $this->string('search')->trim()->toString() : null;
    }
}
