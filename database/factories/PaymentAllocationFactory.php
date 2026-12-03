<?php

namespace Database\Factories;

use App\Models\Installment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Allocation of a payment to an installment. By default it creates an
 * installment and a payment of that installment's remaining amount on the same
 * invoice (the payment is saved without PaymentFactory's own auto-allocation),
 * allocates the whole payment to it and recomputes installment and invoice.
 *
 * @extends Factory<PaymentAllocation>
 */
class PaymentAllocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'installment_id' => Installment::factory(),
            'payment_id' => fn (array $attributes) => self::paymentFor(Installment::query()->whereKey($attributes['installment_id'])->firstOrFail()),
            'amount' => fn (array $attributes) => Payment::query()->whereKey($attributes['payment_id'])->firstOrFail()->amount,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (PaymentAllocation $allocation): void {
            $invoice = $allocation->payment()->first()?->invoice()->first();
            if ($invoice !== null && ! $invoice->isCancelled()) {
                PaymentFactory::syncInvoice($invoice);
            }
        });
    }

    private static function paymentFor(Installment $installment): int
    {
        $payment = Payment::factory()->make([
            'invoice_id' => $installment->invoice_id,
            'amount' => $installment->remaining_amount,
        ]);
        $payment->save();

        return $payment->getKey();
    }
}
