<?php

namespace Tests\Unit\Accounting\Concerns;

use App\Enums\PaymentMethod;
use App\Enums\VoucherType;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Services\Accounting\JournalService;
use Throwable;

/**
 * Ledger fixtures shared by the accounting unit and feature tests. Expects the
 * system chart of accounts to be seeded (TestCase::seedChartOfAccounts()).
 */
trait BuildsLedgerFixtures
{
    protected function account(string $code): Account
    {
        return Account::query()->where('code', $code)->firstOrFail();
    }

    /** @param  array<string, mixed>  $attributes */
    protected function makeInvoice(string $fee = '10000.00', string $date = '2026-12-01', array $attributes = []): Invoice
    {
        return Invoice::factory()->create([
            'invoice_date' => $date,
            'final_fee' => $fee,
            ...$attributes,
        ])->fresh();
    }

    protected function makePayment(Invoice $invoice, string $amount, string $date = '2026-12-05', PaymentMethod $method = PaymentMethod::Cash): Payment
    {
        return Payment::factory()->for($invoice)->method($method)->create([
            'amount' => $amount,
            'payment_date' => $date,
            'deposit_account_id' => null,
        ])->fresh();
    }

    protected function expenseCategory(string $accountCode = '5100'): ExpenseCategory
    {
        return ExpenseCategory::factory()->create(['account_id' => $this->account($accountCode)->getKey()]);
    }

    /** An approved expense paid at approval (cash by default), not yet posted. */
    protected function makePaidExpense(string $amount = '5000.00', string $date = '2026-12-03', string $accountCode = '5100'): Expense
    {
        return Expense::factory()->approved()->create([
            'expense_category_id' => $this->expenseCategory($accountCode)->getKey(),
            'amount' => $amount,
            'expense_date' => $date,
            'payment_method' => PaymentMethod::Cash,
            'paid_at' => $date,
            'payment_account_id' => null,
        ])->fresh();
    }

    /** An approved, unpaid expense (a payable), not yet posted. */
    protected function makeUnpaidExpense(string $amount = '3000.00', string $date = '2026-12-02', string $accountCode = '5300', ?string $vendor = 'Link3 Technologies'): Expense
    {
        return Expense::factory()->approved()->unpaid()->create([
            'expense_category_id' => $this->expenseCategory($accountCode)->getKey(),
            'amount' => $amount,
            'expense_date' => $date,
            'vendor' => $vendor,
        ])->fresh();
    }

    /**
     * Posts a manual voucher. $lines: list of [account code, debit, credit].
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     */
    protected function postManual(array $lines, string $date = '2026-12-10', VoucherType $type = VoucherType::Journal, ?string $narration = 'Manual voucher'): JournalEntry
    {
        return app(JournalService::class)->createAndPost($this->voucherData($lines, $date, $type, $narration));
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     * @return array<string, mixed>
     */
    protected function voucherData(array $lines, string $date = '2026-12-10', VoucherType $type = VoucherType::Journal, ?string $narration = 'Manual voucher'): array
    {
        return [
            'voucher_type' => $type->value,
            'entry_date' => $date,
            'reference' => 'REF-1',
            'narration' => $narration,
            'lines' => array_map(fn (array $line): array => [
                'account_id' => $this->account($line[0])->getKey(),
                'debit' => $line[1],
                'credit' => $line[2],
                'description' => null,
                'student_id' => $line[3] ?? null,
            ], $lines),
        ];
    }

    /** Runs the callback and asserts it fails with the given business-rule status (and code). */
    protected function assertBusinessRule(callable $callback, int $status, ?string $code = null): BusinessRuleException
    {
        try {
            $callback();
        } catch (BusinessRuleException $exception) {
            $this->assertSame($status, $exception->status(), $exception->getMessage());
            if ($code !== null) {
                $this->assertSame($code, $exception->errorCode(), $exception->getMessage());
            }

            return $exception;
        } catch (Throwable $other) {
            $this->fail('Expected BusinessRuleException, got '.$other::class.': '.$other->getMessage());
        }

        $this->fail('Expected BusinessRuleException was not thrown.');
    }
}
