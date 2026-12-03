<?php

namespace App\Models;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Journal voucher header.
 *
 * Lifecycle: draft (editable, deletable) → posted (immutable) → reversed.
 * Integrity guards (BusinessRuleException, HTTP 409):
 *  - only drafts can be deleted;
 *  - once posted or reversed, only `status` (posted → reversed), `reversed_by_entry_id`
 *    (set once), `reversed_at`, `reversal_reason` and `updated_by` may change;
 *  - lines can only be written while the entry is a draft (see JournalLine), so
 *    an entry must be created as draft, given its lines, then switched to posted.
 *
 * @property int $id
 * @property string $voucher_no
 * @property VoucherType $voucher_type
 * @property CarbonImmutable $entry_date
 * @property int $accounting_period_id
 * @property string|null $reference
 * @property string|null $narration
 * @property JournalStatus $status
 * @property bool $is_system
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $source_event
 * @property string $total_debit
 * @property string $total_credit
 * @property CarbonImmutable|null $posted_at
 * @property int|null $posted_by
 * @property int|null $reversal_of_id
 * @property int|null $reversed_by_entry_id
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversal_reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns;

    /** Columns that may still change once an entry is posted or reversed. */
    private const array MUTABLE_AFTER_POSTING = [
        'status', 'reversed_by_entry_id', 'reversed_at', 'reversal_reason', 'updated_by', 'updated_at',
    ];

    protected $fillable = [
        'voucher_no', 'voucher_type', 'entry_date', 'accounting_period_id', 'reference', 'narration',
        'status', 'is_system', 'source_type', 'source_id', 'source_event', 'total_debit', 'total_credit',
        'posted_at', 'posted_by', 'reversal_of_id', 'reversed_by_entry_id', 'reversed_at',
        'reversal_reason', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'status' => 'draft',
        'is_system' => false,
        'total_debit' => '0.00',
        'total_credit' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'voucher_type' => VoucherType::class,
            'entry_date' => 'date',
            'status' => JournalStatus::class,
            'is_system' => 'boolean',
            'source_id' => 'integer',
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            $entry->guardPostedEntryUpdate();
        });

        static::deleting(function (JournalEntry $entry): void {
            if ($entry->getRawOriginal('status') !== JournalStatus::Draft->value) {
                throw new BusinessRuleException(
                    "Journal entry {$entry->voucher_no} is not a draft and cannot be deleted. Reverse it instead.",
                    409,
                );
            }
        });
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return BelongsTo<AccountingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    /**
     * The original entry that this entry reverses.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of_id');
    }

    /**
     * The entry that reversed this one (via `reversed_by_entry_id` on this row).
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversed_by_entry_id');
    }

    /**
     * The entry pointing back at this one via its `reversal_of_id` (inverse of reversalOf).
     *
     * @return HasOne<JournalEntry, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(JournalEntry::class, 'reversal_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * The business document that produced this entry (Invoice, InvoiceAdjustment, Payment, Expense).
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isDraft(): bool
    {
        return $this->status === JournalStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === JournalStatus::Posted;
    }

    public function isReversed(): bool
    {
        return $this->status === JournalStatus::Reversed;
    }

    /** Σdebit = Σcredit > 0 over the entry's lines (one query unless `lines` is loaded). */
    public function isBalanced(): bool
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get(['debit', 'credit']);
        $debit = Money::sum($lines->pluck('debit'));

        return Money::isPositive($debit) && Money::eq($debit, Money::sum($lines->pluck('credit')));
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function posted(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), JournalStatus::Posted->value);
    }

    /**
     * Entries that count in ledger balances: posted and reversed (the reversal
     * entry offsets the original). Drafts are excluded.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inLedger(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [JournalStatus::Posted->value, JournalStatus::Reversed->value]);
    }

    private function guardPostedEntryUpdate(): void
    {
        $original = JournalStatus::tryFrom((string) $this->getRawOriginal('status'));
        if ($original === null || $original === JournalStatus::Draft) {
            return;
        }

        $voucher = $this->getRawOriginal('voucher_no');
        $forbidden = array_values(array_diff(array_keys($this->getDirty()), self::MUTABLE_AFTER_POSTING));
        if ($forbidden !== []) {
            throw new BusinessRuleException(
                "Journal entry {$voucher} is {$original->value} and cannot be modified (".implode(', ', $forbidden).').',
                409,
            );
        }

        if ($this->isDirty('status') && ! ($original === JournalStatus::Posted && $this->status === JournalStatus::Reversed)) {
            throw new BusinessRuleException(
                "Journal entry {$voucher} cannot change status from {$original->value} to {$this->status->value}.",
                409,
            );
        }

        if ($this->isDirty('reversed_by_entry_id') && $this->getRawOriginal('reversed_by_entry_id') !== null) {
            throw new BusinessRuleException("Journal entry {$voucher} has already been reversed.", 409);
        }
    }
}
