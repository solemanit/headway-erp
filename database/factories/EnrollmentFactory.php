<?php

namespace Database\Factories;

use App\Enums\DiscountCategory;
use App\Enums\DiscountStatus;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentPlan;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Active, full-payment enrollment without a discount and without a batch.
 * `regular_fee` is the course fee snapshot; `discount_amount` and `final_fee`
 * are always derived from the discount fields (final = regular − discount).
 * Enrollment numbers use the 50000–99999 range so they never collide with
 * DocumentNumberService.
 *
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    public function definition(): array
    {
        $enrolledOn = now()->subDays(fake()->numberBetween(0, 120));

        return [
            'student_id' => Student::factory(),
            'course_id' => Course::factory(),
            'batch_id' => null,
            'instructor_id' => null,
            'enrollment_date' => $enrolledOn->toDateString(),
            'enrollment_no' => fn (array $attributes) => 'ENR-'.CarbonImmutable::parse($attributes['enrollment_date'])->format('Y')
                .'-'.fake()->unique()->numberBetween(50000, 99999),
            'regular_fee' => fn (array $attributes) => Money::of(
                Course::withTrashed()->whereKey($attributes['course_id'])->value('regular_fee'),
            ),
            'discount_type' => DiscountType::None,
            'discount_value' => '0.00',
            'discount_amount' => fn (array $attributes) => self::discountFor(
                $attributes['regular_fee'], $attributes['discount_type'], $attributes['discount_value'],
            ),
            'discount_category' => null,
            'promotion_id' => null,
            'discount_reason' => null,
            'discount_status' => DiscountStatus::NotRequired,
            'discount_approved_by' => null,
            'discount_approved_at' => null,
            'final_fee' => fn (array $attributes) => Money::max(Money::sub($attributes['regular_fee'], $attributes['discount_amount']), '0'),
            'initial_payment' => '0.00',
            'payment_plan' => PaymentPlan::Full,
            'installment_count' => null,
            'first_due_date' => null,
            'status' => EnrollmentStatus::Active,
            'transferred_from_id' => null,
            'transferred_to_id' => null,
            'cancelled_at' => null,
            'cancelled_by' => null,
            'cancellation_reason' => null,
            'completed_at' => null,
            'idempotency_key' => null,
            'notes' => null,
        ];
    }

    /** Places the enrollment in the batch (same course and instructor as the batch). */
    public function forBatch(Batch $batch): static
    {
        return $this->state([
            'course_id' => $batch->course_id,
            'batch_id' => $batch->getKey(),
            'instructor_id' => $batch->instructor_id,
        ]);
    }

    /** A general discount small enough not to need approval (default 10%). */
    public function discounted(DiscountType $type = DiscountType::Percentage, string $value = '10.00'): static
    {
        return $this->state([
            'discount_type' => $type,
            'discount_value' => Money::of($value),
            'discount_category' => DiscountCategory::General,
            'discount_reason' => 'Admission fair discount',
            'discount_status' => DiscountStatus::NotRequired,
        ]);
    }

    /** Special-approval discount awaiting a decision: no invoice and no initial payment yet. */
    public function pendingApproval(): static
    {
        return $this->state([
            'status' => EnrollmentStatus::PendingApproval,
            'discount_type' => DiscountType::Percentage,
            'discount_value' => '30.00',
            'discount_category' => DiscountCategory::SpecialApproval,
            'discount_reason' => 'Financial hardship: family income below the support threshold.',
            'discount_status' => DiscountStatus::Pending,
            'discount_approved_by' => null,
            'discount_approved_at' => null,
            'initial_payment' => '0.00',
        ]);
    }

    public function withApprovedDiscount(): static
    {
        return $this->state(fn () => [
            'status' => EnrollmentStatus::Active,
            'discount_type' => DiscountType::Percentage,
            'discount_value' => '30.00',
            'discount_category' => DiscountCategory::SpecialApproval,
            'discount_reason' => 'Sibling already enrolled at Headway IT.',
            'discount_status' => DiscountStatus::Approved,
            'discount_approved_by' => User::factory(),
            'discount_approved_at' => now(),
        ]);
    }

    /** Full scholarship: final fee 0 (allowed only for the scholarship category). */
    public function scholarship(): static
    {
        return $this->state(fn () => [
            'discount_type' => DiscountType::Percentage,
            'discount_value' => '100.00',
            'discount_category' => DiscountCategory::Scholarship,
            'discount_reason' => 'Merit scholarship for top performer in the admission test.',
            'discount_status' => DiscountStatus::Approved,
            'discount_approved_by' => User::factory(),
            'discount_approved_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->pendingApproval()->state(['status' => EnrollmentStatus::Rejected, 'discount_status' => DiscountStatus::Rejected]);
    }

    public function installmentPlan(int $count = 3): static
    {
        return $this->state([
            'payment_plan' => PaymentPlan::Installment,
            'installment_count' => $count,
            'first_due_date' => fn (array $attributes) => CarbonImmutable::parse($attributes['enrollment_date'])->addMonthNoOverflow()->toDateString(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => EnrollmentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => User::factory(),
            'cancellation_reason' => fake()->randomElement([
                'Student relocated outside Dhaka.', 'Student could not continue due to job schedule.',
                'Duplicate admission entered by mistake.',
            ]),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => EnrollmentStatus::Completed, 'completed_at' => now()]);
    }

    private static function discountFor(mixed $regularFee, DiscountType|string $type, mixed $value): string
    {
        return match ($type instanceof DiscountType ? $type : DiscountType::from($type)) {
            DiscountType::None => Money::zero(),
            DiscountType::Fixed => Money::min($value, $regularFee),
            DiscountType::Percentage => Money::percent($regularFee, $value),
        };
    }
}
