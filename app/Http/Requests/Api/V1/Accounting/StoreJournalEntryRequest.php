<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\VoucherType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/journal-entries — a manual voucher:
 * {voucher_type, entry_date, reference?, narration?, post?,
 *  lines: [{account_id, debit?, credit?, description?, student_id?}, ...]}.
 * Saved as a draft; with post=true it is validated and posted in one step
 * (requires journal_entries.approve). Double-entry rules (balance, one side per
 * line, active non-group accounts, open period, voucher-type rules) are
 * enforced by JournalService (422 code "journal_invalid").
 */
class StoreJournalEntryRequest extends FormRequest
{
    public const string MAX_AMOUNT = '9999999999999.99';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'voucher_type' => ['required', 'string', Rule::in(VoucherType::values())],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'narration' => ['nullable', 'string', 'max:2000'],
            'post' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*' => ['required', 'array'],
            'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')],
            'lines.*.debit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.credit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'lines.*.account_id' => 'line account',
            'lines.*.debit' => 'line debit',
            'lines.*.credit' => 'line credit',
            'lines.*.description' => 'line description',
            'lines.*.student_id' => 'line student',
        ];
    }

    /**
     * @return array{voucher_type: string, entry_date: string, reference: string|null, narration: string|null, lines: list<array{account_id: int, debit: string|null, credit: string|null, description: string|null, student_id: int|null}>}
     */
    public function entryData(): array
    {
        $lines = [];
        foreach (array_values((array) $this->input('lines', [])) as $line) {
            $line = (array) $line;
            $lines[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => isset($line['debit']) && $line['debit'] !== '' ? (string) $line['debit'] : null,
                'credit' => isset($line['credit']) && $line['credit'] !== '' ? (string) $line['credit'] : null,
                'description' => isset($line['description']) && trim((string) $line['description']) !== '' ? trim((string) $line['description']) : null,
                'student_id' => isset($line['student_id']) && $line['student_id'] !== '' ? (int) $line['student_id'] : null,
            ];
        }

        return [
            'voucher_type' => $this->string('voucher_type')->toString(),
            'entry_date' => $this->string('entry_date')->toString(),
            'reference' => $this->filled('reference') ? $this->string('reference')->trim()->toString() : null,
            'narration' => $this->filled('narration') ? $this->string('narration')->trim()->toString() : null,
            'lines' => $lines,
        ];
    }

    public function postsImmediately(): bool
    {
        return $this->boolean('post');
    }
}
