<?php

namespace App\Http\Resources\V1\Accounting;

use App\Models\JournalEntry;
use App\Support\AmountInWords;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A journal voucher. Lines, period and people are included when loaded.
 *
 * @property JournalEntry $resource
 */
class JournalEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $entry = $this->resource;
        $user = $request->user();
        $editable = $entry->isDraft() && ! $entry->is_system;

        return [
            'id' => $entry->id,
            'voucher_no' => $entry->voucher_no,
            'voucher_type' => $entry->voucher_type->value,
            'voucher_type_label' => $entry->voucher_type->label(),
            'entry_date' => $entry->entry_date->toDateString(),
            'accounting_period_id' => $entry->accounting_period_id,
            'period' => $this->whenLoaded('period', fn () => $entry->period === null ? null : [
                'id' => $entry->period->id,
                'name' => $entry->period->name,
                'fiscal_year' => $entry->period->fiscal_year,
                'status' => $entry->period->status->value,
            ]),
            'reference' => $entry->reference,
            'narration' => $entry->narration,
            'status' => $entry->status->value,
            'status_label' => $entry->status->label(),
            'is_system' => $entry->is_system,
            'source' => $entry->source_type === null ? null : [
                'type' => Str::snake(class_basename($entry->source_type)),
                'id' => $entry->source_id,
                'event' => $entry->source_event,
            ],
            'total_debit' => Money::of($entry->total_debit),
            'total_credit' => Money::of($entry->total_credit),
            'is_balanced' => Money::eq($entry->total_debit, $entry->total_credit) && Money::isPositive($entry->total_debit),
            'amount_in_words' => AmountInWords::bdt($entry->total_debit),
            'posted_at' => $entry->posted_at?->toIso8601String(),
            'posted_by' => $this->whenLoaded('postedBy', fn () => $entry->postedBy === null ? null : ['id' => $entry->postedBy->id, 'name' => $entry->postedBy->name]),
            'created_by' => $this->whenLoaded('creator', fn () => $entry->creator === null ? null : ['id' => $entry->creator->id, 'name' => $entry->creator->name]),
            'reversal_of' => $this->whenLoaded('reversalOf', fn () => $entry->reversalOf === null ? null : [
                'id' => $entry->reversalOf->id,
                'voucher_no' => $entry->reversalOf->voucher_no,
            ]),
            'reversed_by' => $this->whenLoaded('reversedBy', fn () => $entry->reversedBy === null ? null : [
                'id' => $entry->reversedBy->id,
                'voucher_no' => $entry->reversedBy->voucher_no,
            ]),
            'reversed_at' => $entry->reversed_at?->toIso8601String(),
            'reversal_reason' => $entry->reversal_reason,
            'lines' => JournalLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $entry->created_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $editable && $user->can('update', $entry),
                'delete' => $editable && $user->can('delete', $entry),
                'post' => $entry->isDraft() && $user->can('approve', $entry),
                'reverse' => $entry->isPosted() && ! $entry->is_system && $entry->reversal_of_id === null && $user->can('approve', $entry),
                'print' => $user->can('print', $entry),
            ]),
        ];
    }
}
