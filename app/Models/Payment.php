<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalizesDateColumns;
use App\Models\Concerns\PreventsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Money received against an invoice. Permanent and essentially immutable:
 * after creation only `status` (completed → voided), the void details
 * (`voided_by`, `voided_at`, `void_reason`), `journal_entry_id` (set once) and
 * `notes` may change (BusinessRuleException, HTTP 409). Never deleted.
 *
 * @property int $id
 * @property string $transaction_ref
 * @property string $receipt_no
 * @property int $invoice_id
 * @property int $enrollment_id
 * @property int $student_id
 * @property string $amount
 * @property CarbonImmutable $payment_date
 * @property PaymentMethod $payment_method
 * @property string|null $method_reference
 * @property int|null $deposit_account_id
 * @property string|null $notes
 * @property PaymentStatus $status
 * @property int|null $received_by
 * @property int|null $voided_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property string|null $idempotency_key
 * @property int|null $journal_entry_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, HasFactory, NormalizesDateColumns, PreventsDeletion;

    private const array MUTABLE_COLUMNS = [
        'status', 'voided_by', 'voided_at', 'void_reason', 'journal_entry_id', 'notes', 'updated_at',
    ];

    protected $fillable = [
        'transaction_ref', 'receipt_no', 'invoice_id', 'enrollment_id', 'student_id', 'amount',
        'payment_date', 'payment_method', 'method_reference', 'deposit_account_id', 'notes', 'status',
        'received_by', 'voided_by', 'voided_at', 'void_reason', 'idempotency_key', 'journal_entry_id',
    ];

    protected $attributes = ['status' => 'completed'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'payment_method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Payment $payment): void {
            $receipt = $payment->getRawOriginal('receipt_no');

            $forbidden = array_values(array_diff(array_keys($payment->getDirty()), self::MUTABLE_COLUMNS));
            if ($forbidden !== []) {
                throw new BusinessRuleException(
                    "Payment {$receipt} cannot be edited (".implode(', ', $forbidden).'). Void it and record a new payment instead.',
                    409,
                );
            }

            if ($payment->isDirty('status')
                && ! ($payment->getRawOriginal('status') === PaymentStatus::Completed->value && $payment->status === PaymentStatus::Voided)) {
                throw new BusinessRuleException("Payment {$receipt} can only change from completed to voided.", 409);
            }

            if ($payment->isDirty('journal_entry_id') && $payment->getRawOriginal('journal_entry_id') !== null) {
                throw new BusinessRuleException("Payment {$receipt} is already linked to a journal entry.", 409);
            }
        });
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * Installments this payment was allocated to (pivot `amount` = allocated amount).
     *
     * @return BelongsToMany<Installment, $this>
     */
    public function installments(): BelongsToMany
    {
        return $this->belongsToMany(Installment::class, 'payment_allocations')
            ->withPivot(['id', 'amount'])
            ->withTimestamps();
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function depositAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deposit_account_id');
    }

    /**
     * The receipt voucher that recorded this payment (payment.received).
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * All ledger entries sourced from this payment (received and, if voided, its reversal).
     *
     * @return MorphMany<JournalEntry, $this>
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoided(): bool
    {
        return $this->status === PaymentStatus::Voided;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function completed(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PaymentStatus::Completed->value);
    }

    /**
     * Matches receipt number, transaction reference or method reference.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';
        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('receipt_no'), 'like', $like)
            ->orWhere($q->qualifyColumn('transaction_ref'), 'like', $like)
            ->orWhere($q->qualifyColumn('method_reference'), 'like', $like));
    }
}
