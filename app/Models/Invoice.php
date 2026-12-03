<?php

namespace App\Models;

use App\Enums\InstallmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentPlan;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Course fee invoice (exactly one per activated enrollment).
 *
 * total_amount = final_fee + tax_amount − transfer_credit + adjustment_total;
 * balance_due = total_amount − paid_amount. Invoices are permanent
 * (PreventsDeletion) and a cancelled invoice can no longer be updated.
 *
 * @property-read bool $is_overdue Has an overdue installment, or (full plan) is past due with a balance.
 * @property int $id
 * @property string $invoice_no
 * @property int $enrollment_id
 * @property int $student_id
 * @property int $course_id
 * @property CarbonImmutable $invoice_date
 * @property CarbonImmutable|null $due_date
 * @property string $regular_fee
 * @property string $discount_amount
 * @property string $final_fee
 * @property string $tax_rate
 * @property string $tax_amount
 * @property string $transfer_credit
 * @property string $adjustment_total
 * @property string $total_amount
 * @property string $paid_amount
 * @property string $balance_due
 * @property InvoiceStatus $status
 * @property PaymentPlan $payment_plan
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, PreventsDeletion;

    protected $fillable = [
        'invoice_no', 'enrollment_id', 'student_id', 'course_id', 'invoice_date', 'due_date',
        'regular_fee', 'discount_amount', 'final_fee', 'tax_rate', 'tax_amount', 'transfer_credit',
        'adjustment_total', 'total_amount', 'paid_amount', 'balance_due', 'status', 'payment_plan',
        'notes', 'created_by', 'cancelled_by', 'cancelled_at', 'cancellation_reason',
    ];

    protected $attributes = [
        'regular_fee' => '0.00',
        'discount_amount' => '0.00',
        'final_fee' => '0.00',
        'tax_rate' => '0.00',
        'tax_amount' => '0.00',
        'transfer_credit' => '0.00',
        'adjustment_total' => '0.00',
        'total_amount' => '0.00',
        'paid_amount' => '0.00',
        'balance_due' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'regular_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'final_fee' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'transfer_credit' => 'decimal:2',
            'adjustment_total' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'payment_plan' => PaymentPlan::class,
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice): void {
            if ($invoice->getRawOriginal('status') === InvoiceStatus::Cancelled->value) {
                throw new BusinessRuleException(
                    "Invoice {$invoice->getRawOriginal('invoice_no')} is cancelled and can no longer be changed.",
                    409,
                );
            }
        });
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

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Installment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<InvoiceAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(InvoiceAdjustment::class);
    }

    /**
     * Ledger entries whose source is this invoice (invoice.issued / invoice.cancelled).
     *
     * @return MorphMany<JournalEntry, $this>
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->status === InvoiceStatus::Cancelled;
    }

    /**
     * Computed overdue flag. Uses the loaded `installments` relation when
     * present; otherwise runs one EXISTS query (eager load installments, or use
     * the overdue() scope, for lists).
     *
     * @return Attribute<bool, never>
     */
    protected function isOverdue(): Attribute
    {
        return Attribute::get(function (): bool {
            if ($this->status === InvoiceStatus::Cancelled || ! Money::isPositive($this->balance_due)) {
                return false;
            }

            $hasOverdueInstallment = $this->relationLoaded('installments')
                ? $this->installments->contains(fn (Installment $installment): bool => $installment->is_overdue)
                : $this->installments()->overdue()->exists();

            if ($hasOverdueInstallment) {
                return true;
            }

            return $this->payment_plan === PaymentPlan::Full
                && $this->due_date !== null
                && $this->due_date->toDateString() < today()->toDateString();
        });
    }

    /**
     * Unpaid and partially paid invoices.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [InvoiceStatus::Unpaid->value, InvoiceStatus::PartiallyPaid->value]);
    }

    /**
     * Outstanding invoices that are overdue (same rule as the is_overdue attribute).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $today = today()->toDateString();

        $query->whereIn($query->qualifyColumn('status'), [InvoiceStatus::Unpaid->value, InvoiceStatus::PartiallyPaid->value])
            ->where($query->qualifyColumn('balance_due'), '>', 0)
            ->where(fn (Builder $q) => $q
                ->whereHas('installments', fn (Builder $installments) => $installments
                    ->whereIn('status', array_map(fn (InstallmentStatus $s): string => $s->value, InstallmentStatus::openStatuses()))
                    ->where('due_date', '<', $today))
                ->orWhere(fn (Builder $full) => $full
                    ->where($full->qualifyColumn('payment_plan'), PaymentPlan::Full->value)
                    ->where($full->qualifyColumn('due_date'), '<', $today)));
    }

    /**
     * Matches invoice number.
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

        $query->where($query->qualifyColumn('invoice_no'), 'like', '%'.$term.'%');
    }
}
