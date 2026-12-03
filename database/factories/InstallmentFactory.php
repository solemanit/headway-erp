<?php

namespace Database\Factories;

use App\Enums\InstallmentStatus;
use App\Enums\PaymentPlan;
use App\Models\Installment;
use App\Models\Invoice;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Low-level installment row. By default it schedules whatever part of the
 * invoice balance is not yet covered by the invoice's open installments, due
 * one month after the previous installment. For realistic multi-installment
 * plans use Invoice::factory()->withInstallments($n) instead.
 *
 * @extends Factory<Installment>
 */
class InstallmentFactory extends Factory
{
    /** Position offset within one create()/make() call, so count(n) yields increasing numbers. */
    private int $batchOffset = 0;

    public function definition(): array
    {
        $invoice = null;
        $invoiceFor = function (array $attributes) use (&$invoice): Invoice {
            return $invoice ??= Invoice::query()->whereKey($attributes['invoice_id'])->firstOrFail();
        };

        return [
            'invoice_id' => Invoice::factory()->state(['payment_plan' => PaymentPlan::Installment]),
            'enrollment_id' => fn (array $attributes) => $invoiceFor($attributes)->enrollment_id,
            'student_id' => fn (array $attributes) => $invoiceFor($attributes)->student_id,
            'installment_no' => fn (array $attributes) => (int) Installment::query()
                ->where('invoice_id', $attributes['invoice_id'])->max('installment_no') + ++$this->batchOffset,
            'due_date' => fn (array $attributes) => $invoiceFor($attributes)->invoice_date
                ->addMonthsNoOverflow($attributes['installment_no'])->toDateString(),
            'amount' => fn (array $attributes) => self::unscheduledBalance($invoiceFor($attributes)),
            'paid_amount' => '0.00',
            'status' => fn (array $attributes) => CarbonImmutable::parse($attributes['due_date'])->toDateString() < today()->toDateString()
                ? InstallmentStatus::Overdue
                : InstallmentStatus::Pending,
            'paid_at' => null,
            'last_reminder_at' => null,
            'reminder_count' => 0,
        ];
    }

    public function dueOn(string $date): static
    {
        return $this->state(fn () => [
            'due_date' => $date,
            'status' => $date < today()->toDateString() ? InstallmentStatus::Overdue : InstallmentStatus::Pending,
        ]);
    }

    public function overdue(): static
    {
        return $this->dueOn(today()->subDays(fake()->numberBetween(3, 40))->toDateString());
    }

    public function upcoming(): static
    {
        return $this->dueOn(today()->addDays(fake()->numberBetween(1, 5))->toDateString());
    }

    public function cancelled(): static
    {
        return $this->state(['status' => InstallmentStatus::Cancelled]);
    }

    private static function unscheduledBalance(Invoice $invoice): string
    {
        $scheduled = Money::sum(
            Installment::query()->where('invoice_id', $invoice->getKey())->open()->get()
                ->map(fn (Installment $installment): string => $installment->remaining_amount),
        );

        return Money::max(Money::sub($invoice->balance_due, $scheduled), '0');
    }
}
