<?php

namespace App\Models;

use App\Enums\DiscountCategory;
use App\Enums\DiscountStatus;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentPlan;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A student's enrollment in a course. `regular_fee` is a snapshot of the
 * course fee at enrollment; `final_fee = regular_fee − discount_amount`.
 * Enrollments are never deleted (cancel or transfer them instead).
 *
 * @property int $id
 * @property string $enrollment_no
 * @property int $student_id
 * @property int $course_id
 * @property int|null $batch_id
 * @property int|null $instructor_id
 * @property CarbonImmutable $enrollment_date
 * @property string $regular_fee
 * @property DiscountType $discount_type
 * @property string $discount_value
 * @property string $discount_amount
 * @property DiscountCategory|null $discount_category
 * @property int|null $promotion_id
 * @property string|null $discount_reason
 * @property DiscountStatus $discount_status
 * @property int|null $discount_approved_by
 * @property CarbonImmutable|null $discount_approved_at
 * @property string $final_fee
 * @property string $initial_payment
 * @property PaymentPlan $payment_plan
 * @property int|null $installment_count
 * @property CarbonImmutable|null $first_due_date
 * @property EnrollmentStatus $status
 * @property int|null $transferred_from_id
 * @property int|null $transferred_to_id
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $completed_at
 * @property string|null $idempotency_key
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns;

    protected $fillable = [
        'enrollment_no', 'student_id', 'course_id', 'batch_id', 'instructor_id', 'enrollment_date',
        'regular_fee', 'discount_type', 'discount_value', 'discount_amount', 'discount_category',
        'promotion_id', 'discount_reason', 'discount_status', 'discount_approved_by', 'discount_approved_at',
        'final_fee', 'initial_payment', 'payment_plan', 'installment_count', 'first_due_date', 'status',
        'transferred_from_id', 'transferred_to_id', 'cancelled_at', 'cancelled_by', 'cancellation_reason',
        'completed_at', 'idempotency_key', 'notes', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'regular_fee' => '0.00',
        'discount_type' => 'none',
        'discount_value' => '0.00',
        'discount_amount' => '0.00',
        'discount_status' => 'not_required',
        'final_fee' => '0.00',
        'initial_payment' => '0.00',
        'payment_plan' => 'full',
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'enrollment_date' => 'date',
            'regular_fee' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_category' => DiscountCategory::class,
            'discount_status' => DiscountStatus::class,
            'discount_approved_at' => 'datetime',
            'final_fee' => 'decimal:2',
            'initial_payment' => 'decimal:2',
            'payment_plan' => PaymentPlan::class,
            'installment_count' => 'integer',
            'first_due_date' => 'date',
            'status' => EnrollmentStatus::class,
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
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

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'instructor_id');
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * The enrollment this one was transferred from.
     *
     * @return BelongsTo<Enrollment, $this>
     */
    public function transferredFrom(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'transferred_from_id');
    }

    /**
     * The enrollment this one was transferred to.
     *
     * @return BelongsTo<Enrollment, $this>
     */
    public function transferredTo(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'transferred_to_id');
    }

    /** @return HasMany<StudentAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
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

    /** @return BelongsTo<User, $this> */
    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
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

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), EnrollmentStatus::Active->value);
    }

    /**
     * Enrollments that block another enrollment of the same student in the same
     * course (active or awaiting discount approval).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [
            EnrollmentStatus::Active->value,
            EnrollmentStatus::PendingApproval->value,
        ]);
    }
}
