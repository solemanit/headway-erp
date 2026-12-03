<?php

namespace App\Models;

use App\Enums\InstallmentStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalizesDateColumns;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\InstallmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Monthly installment of an invoice. Permanent (cancelled, never deleted).
 *
 * @property-read string $remaining_amount amount − paid_amount, never negative; "0.00" when cancelled.
 * @property-read bool $is_overdue Not paid/cancelled and due before today.
 * @property int $id
 * @property int $invoice_id
 * @property int $enrollment_id
 * @property int $student_id
 * @property int $installment_no
 * @property CarbonImmutable $due_date
 * @property string $amount
 * @property string $paid_amount
 * @property InstallmentStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $last_reminder_at
 * @property int $reminder_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Installment extends Model
{
    /** @use HasFactory<InstallmentFactory> */
    use Auditable, HasFactory, NormalizesDateColumns, PreventsDeletion;

    protected $fillable = [
        'invoice_id', 'enrollment_id', 'student_id', 'installment_no', 'due_date', 'amount',
        'paid_amount', 'status', 'paid_at', 'last_reminder_at', 'reminder_count',
    ];

    protected $attributes = [
        'amount' => '0.00',
        'paid_amount' => '0.00',
        'reminder_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => InstallmentStatus::class,
            'paid_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'reminder_count' => 'integer',
        ];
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

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * Payments allocated to this installment (pivot `amount` = allocated amount).
     *
     * @return BelongsToMany<Payment, $this>
     */
    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Payment::class, 'payment_allocations')
            ->withPivot(['id', 'amount'])
            ->withTimestamps();
    }

    /** @return HasMany<PaymentReminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(PaymentReminder::class);
    }

    /** @return Attribute<string, never> */
    protected function remainingAmount(): Attribute
    {
        return Attribute::get(function (): string {
            if ($this->status === InstallmentStatus::Cancelled) {
                return Money::zero();
            }

            return Money::max(Money::sub($this->amount, $this->paid_amount), Money::zero());
        });
    }

    /** @return Attribute<bool, never> */
    protected function isOverdue(): Attribute
    {
        return Attribute::get(fn (): bool => $this->status->isOpen()
            && $this->due_date->toDateString() < today()->toDateString());
    }

    /**
     * Installments still expecting money (pending, partially paid or overdue).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn(
            $query->qualifyColumn('status'),
            array_map(fn (InstallmentStatus $status): string => $status->value, InstallmentStatus::openStatuses()),
        );
    }

    /**
     * Open installments due before today (regardless of whether the daily
     * command has already flagged them `overdue`).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereIn(
            $query->qualifyColumn('status'),
            array_map(fn (InstallmentStatus $status): string => $status->value, InstallmentStatus::openStatuses()),
        )->where($query->qualifyColumn('due_date'), '<', today()->toDateString());
    }
}
