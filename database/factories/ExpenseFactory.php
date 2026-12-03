<?php

namespace Database\Factories;

use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Models\Account;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pending, paid expense by default. approved() sets the approval fields and the
 * payment account but does not post to the ledger (use ExpenseService for
 * ledger-consistent data). Expense numbers use the 50000–99999 range so they
 * never collide with DocumentNumberService.
 *
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /** @var list<array{0: string, 1: string, 2: int, 3: int}> title, vendor, min, max (BDT) */
    private const array TEMPLATES = [
        ['Office rent - Dhanmondi branch', 'Rahman Properties Ltd.', 60000, 150000],
        ['Internet bill (100 Mbps)', 'Link3 Technologies', 3000, 12000],
        ['Electricity bill', 'Dhaka Electric Supply Company (DESCO)', 8000, 35000],
        ['Facebook ad campaign for new batch', 'Meta Platforms (Facebook Ads)', 5000, 40000],
        ['Lab computer purchase', 'Ryans Computers', 45000, 120000],
        ['Networking switch & cables', 'Star Tech & Engineering', 6000, 30000],
        ['Printer toner & paper', 'Bashundhara Paper Mills', 1500, 8000],
        ['Generator servicing', 'Walton Hi-Tech Industries', 2500, 12000],
        ['Staff transport (Pathao)', 'Pathao Ltd.', 500, 4000],
        ['Google Workspace subscription', 'Google Asia Pacific', 2000, 9000],
        ['Office furniture', 'Hatil Complex Ltd.', 15000, 70000],
        ['AC maintenance', 'Butterfly Marketing Ltd.', 2000, 9000],
    ];

    public function definition(): array
    {
        [$title, $vendor, $min, $max] = fake()->randomElement(self::TEMPLATES);
        $method = fake()->randomElement([PaymentMethod::Cash, PaymentMethod::Bkash, PaymentMethod::BankTransfer, PaymentMethod::Nagad]);

        return [
            'expense_date' => now()->subDays(fake()->numberBetween(0, 90))->toDateString(),
            'expense_no' => fn (array $attributes) => 'EXP-'.CarbonImmutable::parse($attributes['expense_date'])->format('Y')
                .'-'.fake()->unique()->numberBetween(50000, 99999),
            'title' => $title,
            'expense_category_id' => ExpenseCategory::factory(),
            'amount' => Money::of(fake()->numberBetween(intdiv($min, 100), intdiv($max, 100)) * 100),
            'payment_method' => $method,
            'payment_status' => ExpensePaymentStatus::Paid,
            'paid_at' => fn (array $attributes) => self::isPaid($attributes) ? $attributes['expense_date'] : null,
            'payment_account_id' => null,
            'vendor' => $vendor,
            'reference_no' => 'BILL-'.fake()->numerify('######'),
            'description' => null,
            'document_path' => null,
            'document_name' => null,
            'document_mime' => null,
            'employee_id' => null,
            'status' => ExpenseStatus::Pending,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
            'journal_entry_id' => null,
            'payment_journal_entry_id' => null,
        ];
    }

    /** Approved; a paid expense gets a payment account matching its payment method. */
    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => ExpenseStatus::Approved,
            'approved_by' => User::factory(),
            'approved_at' => now(),
            'payment_account_id' => fn (array $attributes) => self::isPaid($attributes)
                ? self::accountFactoryFor($attributes['payment_method'])
                : null,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => ExpenseStatus::Rejected,
            'rejected_by' => User::factory(),
            'rejected_at' => now(),
            'rejection_reason' => 'Supporting invoice from the vendor is missing.',
        ]);
    }

    public function cancelled(): static
    {
        return $this->approved()->state(['status' => ExpenseStatus::Cancelled]);
    }

    /** Not yet paid (a payable): no payment method, date or account. */
    public function unpaid(): static
    {
        return $this->state([
            'payment_status' => ExpensePaymentStatus::Unpaid,
            'payment_method' => null,
            'paid_at' => null,
            'payment_account_id' => null,
        ]);
    }

    public function forEmployee(?Employee $employee = null): static
    {
        return $this->state(['employee_id' => $employee ?? Employee::factory()]);
    }

    public function withDocument(): static
    {
        return $this->state(fn () => [
            'document_path' => 'expense-documents/'.fake()->sha1().'.pdf',
            'document_name' => 'vendor-invoice.pdf',
            'document_mime' => 'application/pdf',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private static function isPaid(array $attributes): bool
    {
        $status = $attributes['payment_status'];

        return ($status instanceof ExpensePaymentStatus ? $status : ExpensePaymentStatus::from($status)) === ExpensePaymentStatus::Paid;
    }

    private static function accountFactoryFor(PaymentMethod|string|null $method): AccountFactory
    {
        $method = is_string($method) ? PaymentMethod::from($method) : $method;

        return match ($method) {
            PaymentMethod::Bkash, PaymentMethod::Nagad => Account::factory()->mobileWallet(),
            PaymentMethod::BankTransfer, PaymentMethod::Card => Account::factory()->bank(),
            default => Account::factory()->cash(),
        };
    }
}
