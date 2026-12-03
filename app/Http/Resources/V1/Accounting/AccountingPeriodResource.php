<?php

namespace App\Http\Resources\V1\Accounting;

use App\Models\AccountingPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A monthly accounting period.
 *
 * @property AccountingPeriod $resource
 */
class AccountingPeriodResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $period = $this->resource;
        $user = $request->user();
        $drafts = $period->draft_entries_count ?? null;

        return [
            'id' => $period->id,
            'name' => $period->name,
            'fiscal_year' => $period->fiscal_year,
            'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->end_date->toDateString(),
            'status' => $period->status->value,
            'status_label' => $period->status->label(),
            'closed_at' => $period->closed_at?->toIso8601String(),
            'closed_by' => $this->whenLoaded('closedBy', fn () => $period->closedBy === null ? null : [
                'id' => $period->closedBy->id,
                'name' => $period->closedBy->name,
            ]),
            'draft_entries_count' => $this->whenCounted('draft_entries_count', fn () => (int) $drafts),
            'ledger_entries_count' => $this->whenCounted('ledger_entries_count', fn () => (int) $period->ledger_entries_count),
            'can' => $this->when($user !== null, fn () => [
                'close' => $period->isOpen() && $user->can('manage', $period),
                'reopen' => ! $period->isOpen() && $user->can('manage', $period),
            ]),
        ];
    }
}
