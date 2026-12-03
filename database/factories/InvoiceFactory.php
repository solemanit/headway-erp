<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Enums\InstallmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentPlan;
use App\Models\Enrollment;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Unpaid invoice for a new enrollment, internally consistent:
 * fees are copied from the enrollment, tax_amount = percent(final_fee, tax_rate),
 * total_amount = final_fee + tax_amount − transfer_credit + adjustment_total,
 * balance_due = total_amount − paid_amount and the status follows the amounts.
 * Paid states record real Payment rows (amounts are recomputed from them).
 * Factories do not post to the ledger — use the billing services for that.
 * Invoice numbers use the 500000–999999 range (no clash with DocumentNumberService).
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        $enrollment = null;
        $enrollmentFor = function (array $attributes) use (&$enrollment): Enrollment {
            return $enrollment ??= Enrollment::query()->whereKey($attributes['enrollment_id'])->firstOrFail();
        };

        return [
            'enrollment_id' => Enrollment::factory(),
            'student_id' => fn (array $attributes) => $enrollmentFor($attributes)->student_id,
            'course_id' => fn (array $attributes) => $enrollmentFor($attributes)->course_id,
            'invoice_date' => fn (array $attributes) => $enrollmentFor($attributes)->enrollment_date->toDateString(),
            'invoice_no' => fn (array $attributes) => 'INV-'.CarbonImmutable::parse($attributes['invoice_date'])->format('Y')
                .'-'.fake()->unique()->numberBetween(500000, 999999),
            'due_date' => fn (array $attributes) => CarbonImmutable::parse($attributes['invoice_date'])->addDays(7)->toDateString(),
            'regular_fee' => fn (array $attributes) => $enrollmentFor($attributes)->regular_fee,
            'discount_amount' => fn (array $attributes) => $enrollmentFor($attributes)->discount_amount,
            'final_fee' => fn (array $attributes) => $enrollmentFor($attributes)->final_fee,
            'tax_rate' => '0.00',
            'tax_amount' => fn (array $attributes) => Money::percent($attributes['final_fee'], $attributes['tax_rate']),
            'transfer_credit' => '0.00',
            'adjustment_total' => '0.00',
            'total_amount' => fn (array $attributes) => Money::add(
                Money::sub(Money::add($attributes['final_fee'], $attributes['tax_amount']), $attributes['transfer_credit']),
                $attributes['adjustment_total'],
            ),
            'paid_amount' => '0.00',
            'balance_due' => fn (array $attributes) => Money::sub($attributes['total_amount'], $attributes['paid_amount']),
            'status' => fn (array $attributes) => self::statusFor($attributes['total_amount'], $attributes['paid_amount']),
            'payment_plan' => fn (array $attributes) => $enrollmentFor($attributes)->payment_plan,
            'notes' => null,
            'cancelled_by' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
        ];
    }

    public function withTax(string $rate = '15.00'): static
    {
        return $this->state(['tax_rate' => Money::of($rate)]);
    }

    /**
     * Splits the balance into $count monthly installments (equal split, remainder
     * on the last; due the same day each month from one month after the invoice
     * date), and aligns the invoice and enrollment with an installment plan.
     */
    public function withInstallments(int $count = 3): static
    {
        return $this->afterCreating(function (Invoice $invoice) use ($count): void {
            $firstDue = $invoice->invoice_date->addMonthNoOverflow();
            $number = (int) Installment::query()->where('invoice_id', $invoice->getKey())->max('installment_no');
            $dueDate = $firstDue;

            foreach (Money::split($invoice->balance_due, $count) as $index => $amount) {
                // Same day of month as the invoice date, clamped to month end (Jan 31 → Feb 28 → Mar 31).
                $dueDate = $invoice->invoice_date->addMonthsNoOverflow($index + 1);
                Installment::query()->create([
                    'invoice_id' => $invoice->getKey(),
                    'enrollment_id' => $invoice->enrollment_id,
                    'student_id' => $invoice->student_id,
                    'installment_no' => ++$number,
                    'due_date' => $dueDate->toDateString(),
                    'amount' => $amount,
                    'paid_amount' => '0.00',
                    'status' => $dueDate->toDateString() < today()->toDateString() ? InstallmentStatus::Overdue : InstallmentStatus::Pending,
                ]);
            }

            $invoice->update(['payment_plan' => PaymentPlan::Installment, 'due_date' => $dueDate->toDateString()]);
            $invoice->enrollment()->first()?->update([
                'payment_plan' => PaymentPlan::Installment,
                'installment_count' => $count,
                'first_due_date' => $firstDue->toDateString(),
            ]);
        });
    }

    /** Records a completed payment of half the balance. */
    public function partiallyPaid(): static
    {
        return $this->afterCreating(function (Invoice $invoice): void {
            Payment::factory()->for($invoice)->create(['amount' => Money::div($invoice->balance_due, 2)]);
        });
    }

    /** Records a completed payment of the full balance. */
    public function paid(): static
    {
        return $this->afterCreating(function (Invoice $invoice): void {
            if (Money::isPositive($invoice->balance_due)) {
                Payment::factory()->for($invoice)->create(['amount' => $invoice->balance_due]);
            }
        });
    }

    /** Cancelled before any payment (the enrollment is cancelled too). */
    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => InvoiceStatus::Cancelled,
            'cancelled_by' => User::factory(),
            'cancelled_at' => now(),
            'cancellation_reason' => 'Admission withdrawn before classes started.',
        ])->afterCreating(function (Invoice $invoice): void {
            $invoice->enrollment()->first()?->update([
                'status' => EnrollmentStatus::Cancelled,
                'cancelled_at' => $invoice->cancelled_at,
                'cancelled_by' => $invoice->cancelled_by,
                'cancellation_reason' => $invoice->cancellation_reason,
            ]);
        });
    }

    public static function statusFor(int|float|string|null $total, int|float|string|null $paid): InvoiceStatus
    {
        if (Money::gte($paid, $total)) {
            return InvoiceStatus::Paid;
        }

        return Money::isPositive($paid) ? InvoiceStatus::PartiallyPaid : InvoiceStatus::Unpaid;
    }
}
