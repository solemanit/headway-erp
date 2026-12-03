<?php

namespace Tests\Unit\Accounting;

use App\Enums\ExpensePaymentStatus;
use App\Enums\JournalStatus;
use App\Enums\PaymentMethod;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodService;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\PostingService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class PostingServiceTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private PostingService $posting;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
        $this->posting = app(PostingService::class);
        $this->user = User::factory()->create();
        Auth::login($this->user);
    }

    // -------------------------------------------------------------------- invoices

    public function test_post_invoice_debits_receivable_and_credits_income_and_tax(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01', ['tax_rate' => '15.00']);

        $entry = $this->posting->postInvoice($invoice);

        $this->assertNotNull($entry);
        $this->assertTrue($entry->is_system);
        $this->assertSame(JournalStatus::Posted, $entry->status);
        $this->assertSame(VoucherType::Journal, $entry->voucher_type);
        $this->assertSame('JV-2026-00001', $entry->voucher_no);
        $this->assertSame('2026-12-01', $entry->entry_date->toDateString());
        $this->assertSame($invoice->invoice_no, $entry->reference);
        $this->assertStringContainsString($invoice->invoice_no, (string) $entry->narration);
        $this->assertSame([$invoice->getMorphClass(), $invoice->getKey(), PostingService::INVOICE_ISSUED], [$entry->source_type, $entry->source_id, $entry->source_event]);
        $this->assertSame($this->user->getKey(), $entry->posted_by);
        $this->assertSame($this->user->getKey(), $entry->created_by);
        $this->assertSame('11500.00', $entry->total_debit);

        $this->assertLines($entry, [
            ['1150', '11500.00', '0.00', $invoice->student_id],
            ['4100', '0.00', '10000.00', null],
            ['2120', '0.00', '1500.00', null],
        ]);

        // Idempotent per (source, event).
        $this->assertSame($entry->getKey(), $this->posting->postInvoice($invoice)->getKey());
        $this->assertSame(1, JournalEntry::query()->count());
    }

    public function test_post_invoice_nets_the_transfer_credit_and_skips_zero_invoices(): void
    {
        $transfer = $this->makeInvoice('10000.00', '2026-12-01', ['transfer_credit' => '2000.00']);
        $this->assertLines($this->posting->postInvoice($transfer), [
            ['1150', '8000.00', '0.00', $transfer->student_id],
            ['4100', '0.00', '8000.00', null],
        ]);

        // Credit larger than the fee: the excess reduces the tax line.
        $excess = $this->makeInvoice('1000.00', '2026-12-01', ['tax_rate' => '15.00', 'transfer_credit' => '1100.00']);
        $this->assertLines($this->posting->postInvoice($excess), [
            ['1150', '50.00', '0.00', $excess->student_id],
            ['2120', '0.00', '50.00', null],
        ]);

        $free = $this->makeInvoice('0.00');
        $this->assertNull($this->posting->postInvoice($free));
        $this->assertSame(0, JournalEntry::query()->where('source_id', $free->getKey())->where('source_type', $free->getMorphClass())->count());

        $negative = $this->makeInvoice('1000.00', '2026-12-01', ['transfer_credit' => '1200.00']);
        $this->assertBusinessRule(fn () => $this->posting->postInvoice($negative), 422, 'posting_negative_invoice');
    }

    public function test_postings_into_a_closed_period_are_rejected_without_side_effects(): void
    {
        $periods = app(AccountingPeriodService::class);
        $periods->close($periods->resolveOpenPeriod('2026-11-01'));
        $invoice = $this->makeInvoice('5000.00', '2026-11-20');

        $this->assertBusinessRule(fn () => $this->posting->postInvoice($invoice), 422, 'period_closed');
        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertSame(0, JournalLine::query()->count());
    }

    public function test_reverse_invoice_reverses_the_invoice_and_its_adjustments(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01');
        $issued = $this->posting->postInvoice($invoice);
        $adjustment = InvoiceAdjustment::factory()->for($invoice)->create(['amount' => '-500.00']);
        $adjusted = $this->posting->postInvoiceAdjustment($adjustment);

        $reversal = $this->posting->reverseInvoice($invoice->fresh(), 'Admission withdrawn');

        $this->assertSame(PostingService::INVOICE_CANCELLED, $reversal->source_event);
        $this->assertSame($issued->getKey(), $reversal->reversal_of_id);
        $this->assertSame('2026-12-15', $reversal->entry_date->toDateString());
        $this->assertTrue($reversal->is_system);
        $this->assertStringContainsString('Admission withdrawn', (string) $reversal->narration);
        $this->assertSame(JournalStatus::Reversed, $issued->fresh()->status);
        $this->assertSame(JournalStatus::Reversed, $adjusted->fresh()->status);

        $adjustmentReversal = JournalEntry::query()->where('reversal_of_id', $adjusted->getKey())->firstOrFail();
        $this->assertSame([$adjustment->getMorphClass(), $adjustment->getKey(), PostingService::INVOICE_CANCELLED], [
            $adjustmentReversal->source_type, $adjustmentReversal->source_id, $adjustmentReversal->source_event,
        ]);

        $this->assertSame('0.00', $this->studentReceivable($invoice->student_id));
        $this->assertSame('0.00', $this->balance('4100'));
        $this->assertSame('0.00', $this->balance('4900'));

        // Idempotent.
        $this->assertSame($reversal->getKey(), $this->posting->reverseInvoice($invoice, 'Again')->getKey());
        $this->assertSame(4, JournalEntry::query()->count());

        $this->assertNull($this->posting->reverseInvoice($this->makeInvoice('0.00'), 'Never posted'));
    }

    public function test_post_invoice_adjustment_maps_each_direction(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01');
        $this->posting->postInvoice($invoice);

        $waiver = InvoiceAdjustment::factory()->for($invoice)->create(['amount' => '-500.00']);
        $entry = $this->posting->postInvoiceAdjustment($waiver);
        $this->assertSame(VoucherType::Adjustment, $entry->voucher_type);
        $this->assertSame('AV-2026-00001', $entry->voucher_no);
        $this->assertSame('2026-12-15', $entry->entry_date->toDateString());
        $this->assertSame($invoice->invoice_no, $entry->reference);
        $this->assertLines($entry, [['4900', '500.00', '0.00', null], ['1150', '0.00', '500.00', $invoice->student_id]]);
        $this->assertSame($entry->getKey(), $waiver->journal_entry_id);
        $this->assertSame($entry->getKey(), $waiver->fresh()->journal_entry_id);
        $this->assertSame($entry->getKey(), $this->posting->postInvoiceAdjustment($waiver)->getKey());

        $lateFee = InvoiceAdjustment::factory()->for($invoice)->lateFee('200.00')->create();
        $this->assertLines($this->posting->postInvoiceAdjustment($lateFee), [['1150', '200.00', '0.00', $invoice->student_id], ['4300', '0.00', '200.00', null]]);

        $surcharge = InvoiceAdjustment::factory()->for($invoice)->surcharge('300.00')->create();
        $this->assertLines($this->posting->postInvoiceAdjustment($surcharge), [['1150', '300.00', '0.00', $invoice->student_id], ['4100', '0.00', '300.00', null]]);

        $zero = InvoiceAdjustment::factory()->for($invoice)->create(['amount' => '0.00']);
        $this->assertNull($this->posting->postInvoiceAdjustment($zero));
        $this->assertNull($zero->fresh()->journal_entry_id);

        $wrongSign = InvoiceAdjustment::factory()->for($invoice)->create(['amount' => '100.00']);
        $this->assertBusinessRule(fn () => $this->posting->postInvoiceAdjustment($wrongSign), 422, 'posting_adjustment_sign');

        // 10000 − 500 + 200 + 300
        $this->assertSame('10000.00', $this->studentReceivable($invoice->student_id));
    }

    // -------------------------------------------------------------------- payments

    public function test_post_payment_debits_the_mapped_deposit_account_and_links_the_payment(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01');
        $this->posting->postInvoice($invoice);
        $payment = $this->makePayment($invoice, '4000.00', '2026-12-05', PaymentMethod::Bkash);

        $entry = $this->posting->postPayment($payment);

        $this->assertSame(VoucherType::Receipt, $entry->voucher_type);
        $this->assertSame('RV-2026-00001', $entry->voucher_no);
        $this->assertSame('2026-12-05', $entry->entry_date->toDateString());
        $this->assertSame($payment->receipt_no, $entry->reference);
        $this->assertStringContainsString($payment->receipt_no, (string) $entry->narration);
        $this->assertLines($entry, [['1121', '4000.00', '0.00', null], ['1150', '0.00', '4000.00', $invoice->student_id]]);
        $this->assertSame($entry->getKey(), $payment->journal_entry_id);
        $this->assertSame($entry->getKey(), $payment->fresh()->journal_entry_id);

        $this->assertSame($entry->getKey(), $this->posting->postPayment($payment->fresh())->getKey());
        $this->assertSame('6000.00', $this->studentReceivable($invoice->student_id));
    }

    public function test_post_payment_uses_the_explicit_deposit_account_and_validates_it(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01');
        $bank = Account::factory()->bank()->create();
        $payment = Payment::factory()->for($invoice)->method(PaymentMethod::Card)->create([
            'amount' => '1000.00', 'payment_date' => '2026-12-06', 'deposit_account_id' => $bank->getKey(),
        ]);
        $this->assertSame($bank->getKey(), $this->posting->postPayment($payment)->lines->first()->account_id);

        $income = Payment::factory()->for($invoice)->create([
            'amount' => '500.00', 'payment_date' => '2026-12-06', 'deposit_account_id' => $this->account('4100')->getKey(),
        ]);
        $this->assertBusinessRule(fn () => $this->posting->postPayment($income), 422, 'payment_account_invalid');

        $voided = Payment::factory()->for($invoice)->voided()->create(['amount' => '100.00', 'payment_date' => '2026-12-06', 'deposit_account_id' => null]);
        $this->assertBusinessRule(fn () => $this->posting->postPayment($voided), 409, 'posting_voided_payment');

        $zero = Payment::factory()->for($invoice)->create(['amount' => '0.00', 'payment_date' => '2026-12-06', 'deposit_account_id' => null]);
        $this->assertBusinessRule(fn () => $this->posting->postPayment($zero), 422, 'posting_zero_amount');
    }

    public function test_reverse_payment_offsets_the_receipt(): void
    {
        $invoice = $this->makeInvoice('10000.00', '2026-12-01');
        $this->posting->postInvoice($invoice);
        $payment = $this->makePayment($invoice, '2500.00', '2026-12-05');
        $received = $this->posting->postPayment($payment);

        $reversal = $this->posting->reversePayment($payment, 'Recorded against the wrong student');

        $this->assertSame(VoucherType::Receipt, $reversal->voucher_type);
        $this->assertSame(PostingService::PAYMENT_VOIDED, $reversal->source_event);
        $this->assertSame('2026-12-15', $reversal->entry_date->toDateString());
        $this->assertStringContainsString("Payment {$payment->receipt_no} voided: Recorded against the wrong student", (string) $reversal->narration);
        $this->assertLines($reversal, [['1110', '0.00', '2500.00', null], ['1150', '2500.00', '0.00', $invoice->student_id]]);
        $this->assertSame(JournalStatus::Reversed, $received->fresh()->status);
        $this->assertSame('10000.00', $this->studentReceivable($invoice->student_id));
        $this->assertSame('0.00', $this->balance('1110'));

        $this->assertSame($reversal->getKey(), $this->posting->reversePayment($payment, 'Again')->getKey());

        $unposted = $this->makePayment($invoice, '100.00');
        $this->assertBusinessRule(fn () => $this->posting->reversePayment($unposted, 'Never posted'), 409, 'posting_missing');
    }

    // -------------------------------------------------------------------- expenses

    public function test_post_expense_paid_at_approval_credits_the_payment_account(): void
    {
        $expense = $this->makePaidExpense('5000.00', '2026-12-03', '5100');

        $entry = $this->posting->postExpense($expense);

        $this->assertSame(VoucherType::Payment, $entry->voucher_type);
        $this->assertSame('PV-2026-00001', $entry->voucher_no);
        $this->assertSame('2026-12-03', $entry->entry_date->toDateString());
        $this->assertSame($expense->expense_no, $entry->reference);
        $this->assertLines($entry, [['5100', '5000.00', '0.00', null], ['1110', '0.00', '5000.00', null]]);

        $fresh = $expense->fresh();
        $this->assertSame($entry->getKey(), $fresh->journal_entry_id);
        $this->assertSame($this->account('1110')->getKey(), $fresh->payment_account_id);
        $this->assertSame($entry->getKey(), $this->posting->postExpense($fresh)->getKey());

        $bank = Account::factory()->bank()->create();
        $explicit = Expense::factory()->approved()->create([
            'expense_category_id' => $this->expenseCategory('5400')->getKey(),
            'amount' => '1200.00', 'expense_date' => '2026-12-04', 'payment_method' => PaymentMethod::BankTransfer,
            'paid_at' => '2026-12-04', 'payment_account_id' => $bank->getKey(),
        ]);
        $this->assertLines($this->posting->postExpense($explicit), [['5400', '1200.00', '0.00', null], [$bank->code, '0.00', '1200.00', null]]);
    }

    public function test_post_expense_unpaid_creates_a_payable_and_requires_a_mapped_category(): void
    {
        $expense = $this->makeUnpaidExpense('3000.00', '2026-12-02', '5300');

        $entry = $this->posting->postExpense($expense);

        $this->assertSame(VoucherType::Journal, $entry->voucher_type);
        $this->assertLines($entry, [['5300', '3000.00', '0.00', null], ['2110', '0.00', '3000.00', null]]);
        $this->assertNull($expense->fresh()->payment_account_id);
        $this->assertSame('3000.00', $this->balance('2110'));

        $unmapped = Expense::factory()->approved()->unpaid()->create([
            'expense_category_id' => ExpenseCategory::factory()->create(['account_id' => null])->getKey(),
            'expense_date' => '2026-12-02',
        ]);
        $this->assertBusinessRule(fn () => $this->posting->postExpense($unmapped), 422, 'expense_category_unmapped');

        $inactive = $this->makeUnpaidExpense('100.00', '2026-12-02', '5900');
        $this->account('5900')->update(['is_active' => false]);
        $this->assertBusinessRule(fn () => $this->posting->postExpense($inactive), 422, 'expense_category_unmapped');
    }

    public function test_post_expense_payment_settles_the_payable(): void
    {
        $expense = $this->makeUnpaidExpense('3000.00', '2026-12-02', '5300');
        $this->assertBusinessRule(fn () => $this->posting->postExpensePayment($expense), 409, 'posting_missing');

        $this->posting->postExpense($expense);

        $missingDate = $expense->fresh();
        $this->assertBusinessRule(fn () => $this->posting->postExpensePayment($missingDate), 422);

        $expense->fresh()->update([
            'payment_method' => PaymentMethod::Bkash,
            'payment_status' => ExpensePaymentStatus::Paid,
            'paid_at' => '2026-12-12',
        ]);
        $paid = $expense->fresh();

        $entry = $this->posting->postExpensePayment($paid);

        $this->assertSame(VoucherType::Payment, $entry->voucher_type);
        $this->assertSame(PostingService::EXPENSE_PAID, $entry->source_event);
        $this->assertSame('2026-12-12', $entry->entry_date->toDateString());
        $this->assertLines($entry, [['2110', '3000.00', '0.00', null], ['1121', '0.00', '3000.00', null]]);
        $this->assertSame($entry->getKey(), $paid->payment_journal_entry_id);
        $this->assertSame($this->account('1121')->getKey(), $paid->fresh()->payment_account_id);
        $this->assertSame('0.00', $this->balance('2110'));
        $this->assertSame($entry->getKey(), $this->posting->postExpensePayment($paid->fresh())->getKey());

        $paidAtApproval = $this->makePaidExpense('800.00', '2026-12-03');
        $this->posting->postExpense($paidAtApproval);
        $this->assertBusinessRule(fn () => $this->posting->postExpensePayment($paidAtApproval->fresh()), 409, 'expense_not_payable');
    }

    public function test_post_expense_payment_rejects_amount_mismatches_and_cancelled_expenses(): void
    {
        $expense = $this->makeUnpaidExpense('3000.00', '2026-12-02');
        $this->posting->postExpense($expense);
        DB::table('expenses')->where('id', $expense->getKey())->update(['amount' => '3500.00', 'paid_at' => '2026-12-12', 'payment_method' => 'cash']);
        $this->assertBusinessRule(fn () => $this->posting->postExpensePayment($expense->fresh()), 409, 'expense_payable_mismatch');

        $cancelled = $this->makeUnpaidExpense('900.00', '2026-12-02');
        $this->posting->postExpense($cancelled);
        $this->posting->reverseExpense($cancelled, 'Duplicate bill');
        $this->assertBusinessRule(fn () => $this->posting->postExpensePayment($cancelled->fresh()), 409, 'posting_reversed');
    }

    public function test_reverse_expense_reverses_the_payment_then_the_approval(): void
    {
        $expense = $this->makeUnpaidExpense('3000.00', '2026-12-02', '5300');
        $approval = $this->posting->postExpense($expense);
        $expense->fresh()->update(['payment_method' => PaymentMethod::Cash, 'payment_status' => ExpensePaymentStatus::Paid, 'paid_at' => '2026-12-10']);
        $payment = $this->posting->postExpensePayment($expense->fresh());

        $reversals = $this->posting->reverseExpense($expense, 'Vendor refunded the bill');

        $this->assertCount(2, $reversals);
        $this->assertSame([PostingService::EXPENSE_PAYMENT_CANCELLED, PostingService::EXPENSE_CANCELLED], array_map(fn (JournalEntry $entry) => $entry->source_event, $reversals));
        $this->assertSame([$payment->getKey(), $approval->getKey()], array_map(fn (JournalEntry $entry) => $entry->reversal_of_id, $reversals));
        $this->assertSame(JournalStatus::Reversed, $approval->fresh()->status);
        $this->assertSame(JournalStatus::Reversed, $payment->fresh()->status);
        foreach (['5300', '2110', '1110'] as $code) {
            $this->assertSame('0.00', $this->balance($code), $code);
        }

        $again = $this->posting->reverseExpense($expense, 'Again');
        $this->assertSame(array_map(fn (JournalEntry $entry) => $entry->getKey(), $reversals), array_map(fn (JournalEntry $entry) => $entry->getKey(), $again));

        $this->assertSame([], $this->posting->reverseExpense($this->makePaidExpense(), 'Never posted'));
    }

    public function test_the_ledger_stays_balanced_after_a_full_cycle(): void
    {
        $invoice = $this->makeInvoice('20000.00', '2026-12-01', ['tax_rate' => '5.00']);
        $this->posting->postInvoice($invoice);
        $this->posting->postInvoiceAdjustment(InvoiceAdjustment::factory()->for($invoice)->discount('1000.00')->create());
        $this->posting->postPayment($this->makePayment($invoice, '5000.00', '2026-12-05'));
        $this->posting->postExpense($this->makePaidExpense('2500.00'));

        $debit = Money::sum(JournalLine::query()->pluck('debit'));
        $credit = Money::sum(JournalLine::query()->pluck('credit'));
        $this->assertSame($debit, $credit);
        $this->assertTrue(app(FinancialStatementService::class)->trialBalance()['is_balanced']);
    }

    // -------------------------------------------------------------------- helpers

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: int|null}>  $expected  [code, debit, credit, student_id]
     */
    private function assertLines(?JournalEntry $entry, array $expected): void
    {
        $this->assertNotNull($entry);

        $actual = JournalLine::query()
            ->where('journal_entry_id', $entry->getKey())
            ->orderBy('line_no')
            ->with('account:id,code')
            ->get()
            ->map(fn (JournalLine $line): array => [$line->account->code, $line->debit, $line->credit, $line->student_id])
            ->all();

        $this->assertSame($expected, $actual);
    }

    private function balance(string $code): string
    {
        return app(FinancialStatementService::class)->accountBalance($this->account($code));
    }

    private function studentReceivable(int $studentId): string
    {
        $lines = JournalLine::query()
            ->where('account_id', $this->account('1150')->getKey())
            ->where('student_id', $studentId)
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', [JournalStatus::Posted->value, JournalStatus::Reversed->value]))
            ->get(['debit', 'credit']);

        return Money::sub(Money::sum($lines->pluck('debit')), Money::sum($lines->pluck('credit')));
    }
}
