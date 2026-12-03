<?php

namespace App\Models;

use App\Enums\AdjustmentType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\PreventsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceAdjustmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Signed change to an invoice total (negative reduces the invoice).
 * Immutable once created: only `journal_entry_id` may be set, once, after
 * the adjustment is posted to the ledger. Never deleted.
 *
 * @property int $id
 * @property int $invoice_id
 * @property AdjustmentType $type
 * @property string $amount
 * @property string $reason
 * @property int|null $journal_entry_id
 * @property int|null $approved_by
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class InvoiceAdjustment extends Model
{
    /** @use HasFactory<InvoiceAdjustmentFactory> */
    use Auditable, HasCreator, HasFactory, PreventsDeletion;

    protected $fillable = ['invoice_id', 'type', 'amount', 'reason', 'journal_entry_id', 'approved_by', 'created_by'];

    protected function casts(): array
    {
        return [
            'type' => AdjustmentType::class,
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (InvoiceAdjustment $adjustment): void {
            $forbidden = array_values(array_diff(array_keys($adjustment->getDirty()), ['journal_entry_id', 'updated_at']));
            $relinking = $adjustment->isDirty('journal_entry_id') && $adjustment->getRawOriginal('journal_entry_id') !== null;

            if ($forbidden !== [] || $relinking) {
                throw new BusinessRuleException(
                    'Invoice adjustments are permanent and cannot be modified. Record a new adjustment instead.',
                    409,
                );
            }
        });
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
