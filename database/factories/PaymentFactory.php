<?php

namespace Database\Factories;

use App\Enums\InstallmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Account;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Completed payment of half the invoice balance by default. After create() it
 * is allocated to the invoice's open installments (oldest due first, as the
 * billing allocator does) and the installments and invoice are recomputed from
 * source rows (completed payments only), so balances stay consistent.
 * Factories do not post to the ledger. Receipt / transaction numbers use the
 * 500000–999999 range (no clash with DocumentNumberService).
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        $invoice = null;
        $invoiceFor = function (array $attributes) use (&$invoice): Invoice {
            return $invoice ??= Invoice::query()->whereKey($attributes['invoice_id'])->firstOrFail();
        };
        $method = fake()->randomElement([
            PaymentMethod::Cash, PaymentMethod::Cash, PaymentMethod::Bkash, PaymentMethod::Bkash,
            PaymentMethod::Nagad, PaymentMethod::BankTransfer, PaymentMethod::Card,
        ]);

        return [
            'invoice_id' => Invoice::factory(),
            'enrollment_id' => fn (array $attributes) => $invoiceFor($attributes)->enrollment_id,
            'student_id' => fn (array $attributes) => $invoiceFor($attributes)->student_id,
            'amount' => fn (array $attributes) => Money::div($invoiceFor($attributes)->balance_due, 2),
            'payment_date' => fn (array $attributes) => self::dateBetween($invoiceFor($attributes)->invoice_date, today()),
            'transaction_ref' => fn (array $attributes) => 'TXN-'.CarbonImmutable::parse($attributes['payment_date'])->format('Ymd')
                .'-'.fake()->unique()->numberBetween(500000, 999999),
            'receipt_no' => fn (array $attributes) => 'RCT-'.CarbonImmutable::parse($attributes['payment_date'])->format('Y')
                .'-'.fake()->unique()->numberBetween(500000, 999999),
            ...self::methodAttributes($method),
            'notes' => null,
            'status' => PaymentStatus::Completed,
            'received_by' => User::factory(),
            'voided_by' => null,
            'voided_at' => null,
            'void_reason' => null,
            'idempotency_key' => null,
            'journal_entry_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Payment $payment): void {
            $invoice = $payment->invoice()->first();
            if ($invoice === null || $invoice->isCancelled()) {
                return;
            }

            if ($payment->allocations()->doesntExist()) {
                self::allocate($payment);
            }

            self::syncInvoice($invoice);
        });
    }

    public function method(PaymentMethod $method): static
    {
        return $this->state(fn () => self::methodAttributes($method));
    }

    public function voided(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Voided,
            'voided_by' => User::factory(),
            'voided_at' => now(),
            'void_reason' => 'Payment recorded against the wrong student.',
        ]);
    }

    /**
     * Recomputes installment paid amounts / statuses from allocations of completed
     * payments, then the invoice paid amount, balance and status from completed payments.
     */
    public static function syncInvoice(Invoice $invoice): void
    {
        $today = today()->toDateString();

        foreach (Installment::query()->where('invoice_id', $invoice->getKey())->get() as $installment) {
            if ($installment->status === InstallmentStatus::Cancelled) {
                continue;
            }

            $paid = Money::sum(PaymentAllocation::query()
                ->where('installment_id', $installment->getKey())
                ->whereHas('payment', fn ($query) => $query->where('status', PaymentStatus::Completed->value))
                ->pluck('amount'));

            $status = match (true) {
                Money::gte($paid, $installment->amount) => InstallmentStatus::Paid,
                $installment->due_date->toDateString() < $today => InstallmentStatus::Overdue,
                Money::isPositive($paid) => InstallmentStatus::PartiallyPaid,
                default => InstallmentStatus::Pending,
            };

            $installment->update([
                'paid_amount' => $paid,
                'status' => $status,
                'paid_at' => $status === InstallmentStatus::Paid ? ($installment->paid_at ?? now()) : null,
            ]);
        }

        $paid = Money::sum(Payment::query()
            ->where('invoice_id', $invoice->getKey())
            ->where('status', PaymentStatus::Completed->value)
            ->pluck('amount'));

        $invoice->update([
            'paid_amount' => $paid,
            'balance_due' => Money::sub($invoice->total_amount, $paid),
            'status' => InvoiceFactory::statusFor($invoice->total_amount, $paid),
        ]);
    }

    /** Allocates the payment to open installments, oldest due date first. */
    private static function allocate(Payment $payment): void
    {
        $remaining = $payment->amount;
        $installments = Installment::query()
            ->where('invoice_id', $payment->invoice_id)
            ->open()
            ->orderBy('due_date')
            ->orderBy('installment_no')
            ->get();

        foreach ($installments as $installment) {
            if (! Money::isPositive($remaining)) {
                break;
            }

            $allocated = Money::sum(PaymentAllocation::query()
                ->where('installment_id', $installment->getKey())
                ->whereHas('payment', fn ($query) => $query->where('status', PaymentStatus::Completed->value))
                ->pluck('amount'));
            $room = Money::sub($installment->amount, $allocated);
            if (! Money::isPositive($room)) {
                continue;
            }

            $amount = Money::min($room, $remaining);
            PaymentAllocation::query()->create([
                'payment_id' => $payment->getKey(),
                'installment_id' => $installment->getKey(),
                'amount' => $amount,
            ]);
            $remaining = Money::sub($remaining, $amount);
        }
    }

    /** @return array<string, mixed> */
    private static function methodAttributes(PaymentMethod $method): array
    {
        return [
            'payment_method' => $method,
            'method_reference' => match ($method) {
                PaymentMethod::Bkash => strtoupper(fake()->bothify('??#?##?#??')),
                PaymentMethod::Nagad => strtoupper(fake()->bothify('#??##?#?')),
                PaymentMethod::BankTransfer => 'DBBL-'.fake()->numerify('##########'),
                PaymentMethod::Card => fake()->randomElement(['VISA', 'MASTERCARD', 'AMEX']).' ****'.fake()->numerify('####'),
                PaymentMethod::Cash, PaymentMethod::Other => null,
            },
            'deposit_account_id' => match ($method) {
                PaymentMethod::Bkash, PaymentMethod::Nagad => Account::factory()->mobileWallet(),
                PaymentMethod::BankTransfer, PaymentMethod::Card => Account::factory()->bank(),
                PaymentMethod::Cash, PaymentMethod::Other => Account::factory()->cash(),
            },
        ];
    }

    private static function dateBetween(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->greaterThanOrEqualTo($to)) {
            return $to->toDateString();
        }

        return $from->addDays(fake()->numberBetween(0, (int) $from->diffInDays($to)))->toDateString();
    }
}
