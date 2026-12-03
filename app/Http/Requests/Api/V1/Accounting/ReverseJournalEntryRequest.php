<?php

namespace App\Http\Requests\Api\V1\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/journal-entries/{entry}/reverse {reason, date?} — the reversal
 * is dated `date` (default today) and must fall in an open period on or after
 * the original entry date.
 */
class ReverseJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function reason(): string
    {
        return $this->string('reason')->trim()->toString();
    }

    public function reversalDate(): ?string
    {
        return $this->filled('date') ? $this->string('date')->toString() : null;
    }
}
