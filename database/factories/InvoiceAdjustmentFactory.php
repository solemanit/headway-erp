<?php

namespace Database\Factories;

use App\Enums\AdjustmentType;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Signed invoice adjustment (negative reduces the invoice). After create() the
 * invoice's adjustment_total, total_amount, balance_due and status are
 * recomputed from all its adjustments. A waiver of 5% of the final fee by
 * default. Factories do not post to the ledger.
 *
 * @extends Factory<InvoiceAdjustment>
 */
class InvoiceAdjustmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'type' => AdjustmentType::Waiver,
            'amount' => fn (array $attributes) => Money::negate(
                Money::percent(Invoice::query()->whereKey($attributes['invoice_id'])->firstOrFail()->final_fee, 5),
            ),
            'reason' => 'Fee waiver approved for a meritorious student.',
            'journal_entry_id' => null,
            'approved_by' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (InvoiceAdjustment $adjustment): void {
            $invoice = $adjustment->invoice()->first();
            if ($invoice === null || $invoice->isCancelled()) {
                return;
            }

            $adjustmentTotal = Money::sum(InvoiceAdjustment::query()->where('invoice_id', $invoice->getKey())->pluck('amount'));
            $total = Money::add(Money::sub(Money::add($invoice->final_fee, $invoice->tax_amount), $invoice->transfer_credit), $adjustmentTotal);

            $invoice->update([
                'adjustment_total' => $adjustmentTotal,
                'total_amount' => $total,
                'balance_due' => Money::sub($total, $invoice->paid_amount),
                'status' => InvoiceFactory::statusFor($total, $invoice->paid_amount),
            ]);
        });
    }

    public function surcharge(string $amount = '500.00'): static
    {
        return $this->state(['type' => AdjustmentType::Surcharge, 'amount' => Money::abs($amount), 'reason' => 'Additional lab usage charge.']);
    }

    public function lateFee(string $amount = '200.00'): static
    {
        return $this->state(['type' => AdjustmentType::LateFee, 'amount' => Money::abs($amount), 'reason' => 'Late payment fee for overdue installment.']);
    }

    public function discount(string $amount = '1000.00'): static
    {
        return $this->state(['type' => AdjustmentType::Discount, 'amount' => Money::negate(Money::abs($amount)), 'reason' => 'Post-admission loyalty discount.']);
    }
}
