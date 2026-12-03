<?php

namespace Tests\Unit\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\VoucherType;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\User;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

/**
 * One fiscal year (Jul 2026 – Jun 2027, today = 15 Dec 2026) of activity:
 *  - 10 Jun 2026 (prior year): other income 5,000 received in cash;
 *  - 05 Jul 2026: capital 100,000 deposited in the bank;
 *  - 01 Dec 2026: invoice 10,000 + 15% VAT = 11,500 (due 08 Dec);
 *  - 02 Dec 2026: internet bill 3,000 approved unpaid (Link3);
 *  - 03 Dec 2026: office rent 2,500 paid in cash;
 *  - 05 Dec 2026: student pays 4,000 cash;
 *  - 08 Dec 2026: computers bought for 20,000 from the bank;
 *  - 15 Dec 2026: waiver of 500 on the invoice;
 *  - a draft voucher of 999 that must not affect any statement.
 */
class FinancialStatementServiceTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private FinancialStatementService $statements;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
        Auth::login(User::factory()->create());
        $this->statements = app(FinancialStatementService::class);

        $posting = app(PostingService::class);

        $this->postManual([['1110', '5000', '0'], ['4200', '0', '5000']], '2026-06-10', VoucherType::Receipt, 'Seminar income');
        $this->postManual([['1131', '100000', '0'], ['3100', '0', '100000']], '2026-07-05', VoucherType::Receipt, 'Capital introduced');

        $this->invoice = $this->makeInvoice('10000.00', '2026-12-01', ['tax_rate' => '15.00']);
        $posting->postInvoice($this->invoice);
        $posting->postExpense($this->makeUnpaidExpense('3000.00', '2026-12-02', '5300', 'Link3 Technologies'));
        $posting->postExpense($this->makePaidExpense('2500.00', '2026-12-03', '5100'));
        $posting->postPayment($this->makePayment($this->invoice, '4000.00', '2026-12-05', PaymentMethod::Cash));
        $this->postManual([['1230', '20000', '0'], ['1131', '0', '20000']], '2026-12-08', VoucherType::Payment, 'Lab computers');
        $posting->postInvoiceAdjustment(InvoiceAdjustment::factory()->for($this->invoice)->create(['amount' => '-500.00']));

        app(JournalService::class)->createDraft($this->voucherData([['1110', '999', '0'], ['4200', '0', '999']], '2026-12-14'));
    }

    public function test_trial_balance_lists_every_balance_and_balances(): void
    {
        $trial = $this->statements->trialBalance();

        $this->assertSame('2026-12-15', $trial['as_of']);
        $this->assertTrue($trial['is_balanced']);
        $this->assertSame('119500.00', $trial['totals']['debit']);
        $this->assertSame('119500.00', $trial['totals']['credit']);
        $this->assertSame('0.00', $trial['totals']['difference']);

        $rows = collect($trial['accounts'])->keyBy('code');
        $this->assertSame(['6500.00', '0.00'], [$rows['1110']['debit'], $rows['1110']['credit']]);
        $this->assertSame(['7000.00', '0.00'], [$rows['1150']['debit'], $rows['1150']['credit']]);
        $this->assertSame(['0.00', '3000.00'], [$rows['2110']['debit'], $rows['2110']['credit']]);
        $this->assertSame(['500.00', '0.00'], [$rows['4900']['debit'], $rows['4900']['credit']]);
        $this->assertFalse($rows->has('5900'));

        $this->assertTrue($this->statements->trialBalance(null, true)['is_balanced']);
        $this->assertTrue(collect($this->statements->trialBalance(null, true)['accounts'])->contains('code', '5900'));

        // As of the prior fiscal year only the seminar income exists.
        $this->assertSame('5000.00', $this->statements->trialBalance('2026-06-30')['totals']['debit']);
    }

    public function test_account_balance_is_on_the_normal_side_and_groups_include_descendants(): void
    {
        $this->assertSame('6500.00', $this->statements->accountBalance($this->account('1110')));
        $this->assertSame('3000.00', $this->statements->accountBalance($this->account('2110')));
        $this->assertSame('93500.00', $this->statements->accountBalance($this->account('1100')));
        $this->assertSame('93500.00', $this->statements->accountBalance($this->account('1100')->getKey()));
        $this->assertSame('-500.00', $this->statements->accountBalance($this->account('4900')));
        $this->assertSame('5000.00', $this->statements->accountBalance($this->account('1110'), '2026-12-02'));
    }

    public function test_income_statement_covers_the_fiscal_year_to_date(): void
    {
        $statement = $this->statements->incomeStatement();

        $this->assertSame(['2026-07-01', '2026-12-15'], [$statement['from'], $statement['to']]);
        $this->assertSame('10000.00', $statement['income']['total']);
        $this->assertSame('500.00', $statement['deductions']['total']);
        $this->assertSame('9500.00', $statement['net_revenue']);
        $this->assertSame('5500.00', $statement['expenses']['total']);
        $this->assertSame('4000.00', $statement['net_profit']);
        $this->assertTrue($statement['is_profit']);

        $prior = $this->statements->incomeStatement('2026-01-01', '2026-06-30');
        $this->assertSame('5000.00', $prior['net_profit']);

        $this->assertBusinessRule(fn () => $this->statements->incomeStatement('2026-12-10', '2026-12-01'), 422);
    }

    public function test_balance_sheet_balances_with_prior_and_current_earnings(): void
    {
        $sheet = $this->statements->balanceSheet();

        $this->assertSame('93500.00', $sheet['assets']['current']['total']);
        $this->assertSame('20000.00', $sheet['assets']['non_current']['total']);
        $this->assertSame('113500.00', $sheet['assets']['total']);
        $this->assertSame('4500.00', $sheet['liabilities']['total']);
        $this->assertSame('100000.00', $sheet['equity']['accounts_total']);
        $this->assertSame('5000.00', $sheet['equity']['prior_years_earnings']);
        $this->assertSame('4000.00', $sheet['equity']['current_year_earnings']);
        $this->assertSame('109000.00', $sheet['equity']['total']);
        $this->assertSame('113500.00', $sheet['total_liabilities_and_equity']);
        $this->assertSame('0.00', $sheet['difference']);
        $this->assertTrue($sheet['is_balanced']);
    }

    public function test_cash_flow_classifies_activities_and_reconciles_to_the_ledger(): void
    {
        $flow = $this->statements->cashFlow();

        $this->assertSame('5000.00', $flow['opening_balance']);
        $this->assertSame('1500.00', $flow['operating']['net']);
        $this->assertSame('-20000.00', $flow['investing']['net']);
        $this->assertSame('100000.00', $flow['financing']['net']);
        $this->assertSame('81500.00', $flow['net_change']);
        $this->assertSame('86500.00', $flow['closing_balance']);
        $this->assertSame('86500.00', $flow['ledger_closing_balance']);
        $this->assertTrue($flow['is_reconciled']);
    }

    public function test_general_ledger_and_books_carry_running_balances(): void
    {
        $ledger = $this->statements->generalLedger('2026-12-01', '2026-12-15', $this->account('1110'));
        $section = $ledger['accounts'][0];

        $this->assertSame('5000.00', $section['opening_balance']);
        $this->assertSame(['2500.00', '6500.00'], array_column($section['lines'], 'balance'));
        $this->assertSame('4000.00', $section['total_debit']);
        $this->assertSame('2500.00', $section['total_credit']);
        $this->assertSame('6500.00', $section['closing_balance']);

        $receivable = $this->statements->generalLedger('2026-12-01', '2026-12-15', $this->account('1150'));
        $this->assertSame($this->invoice->student_id, $receivable['accounts'][0]['lines'][0]['student']['id'] ?? null);

        $all = $this->statements->generalLedger('2026-12-01', '2026-12-15');
        $this->assertSame($all['totals']['debit'], $all['totals']['credit']);

        $cash = $this->statements->cashBook('2026-12-01', '2026-12-15');
        $this->assertSame(['5000.00', '4000.00', '2500.00', '6500.00'], array_values($cash['summary']));

        $bank = $this->statements->bankBook();
        $this->assertSame('0.00', $bank['summary']['opening_balance']);
        $this->assertSame('80000.00', $bank['summary']['closing_balance']);

        $this->assertBusinessRule(fn () => $this->statements->cashBook(null, null, $this->account('1131')), 422);
    }

    public function test_receivables_are_aged_and_reconciled_with_the_ledger(): void
    {
        $report = $this->statements->receivables();

        $this->assertSame(1, $report['invoice_count']);
        $invoice = $report['students'][0]['invoices'][0];
        $this->assertSame($this->invoice->invoice_no, $invoice['invoice_no']);
        $this->assertSame('7000.00', $invoice['balance_due']);
        $this->assertSame(7, $invoice['days_overdue']);
        $this->assertSame('7000.00', $invoice['buckets']['days_1_30']);
        $this->assertSame('7000.00', $report['totals']['balance_due']);
        $this->assertSame('7000.00', $report['reconciliation']['ledger_balance']);
        $this->assertTrue($report['reconciliation']['is_reconciled']);

        $this->assertTrue($this->statements->receivables($this->invoice->student_id)['reconciliation']['is_reconciled']);
        $this->assertSame(0, $this->statements->receivables($this->invoice->student_id + 1000)['invoice_count']);
    }

    public function test_receivables_age_installments_by_their_due_dates(): void
    {
        $invoice = Invoice::factory()->withInstallments(3)->create(['invoice_date' => '2026-09-10', 'final_fee' => '9000.00']);
        app(PostingService::class)->postInvoice($invoice->fresh());

        $report = $this->statements->receivables($invoice->student_id);
        $buckets = $report['students'][0]['invoices'][0]['buckets'];

        // Installments due 10 Oct (66 days), 10 Nov (35 days) and 10 Dec (5 days).
        $this->assertSame('3000.00', $buckets['days_61_90']);
        $this->assertSame('3000.00', $buckets['days_31_60']);
        $this->assertSame('3000.00', $buckets['days_1_30']);
        $this->assertTrue($report['reconciliation']['is_reconciled']);
    }

    public function test_payables_group_unpaid_expenses_by_vendor_and_reconcile(): void
    {
        $report = $this->statements->payables();

        $this->assertSame(1, $report['expense_count']);
        $this->assertSame('Link3 Technologies', $report['vendors'][0]['vendor']);
        $this->assertSame(13, $report['vendors'][0]['expenses'][0]['age_days']);
        $this->assertSame('3000.00', $report['totals']['days_1_30']);
        $this->assertSame('3000.00', $report['reconciliation']['ledger_balance']);
        $this->assertTrue($report['reconciliation']['is_reconciled']);
    }

    public function test_income_summary_splits_income_and_collections(): void
    {
        $summary = $this->statements->incomeSummary();

        $this->assertSame('10000.00', $summary['income']['course_fee_income']);
        $this->assertSame('500.00', $summary['income']['fee_adjustments']);
        $this->assertSame('9500.00', $summary['income']['net_course_fee_income']);
        $this->assertSame('9500.00', $summary['income']['total_income']);
        $this->assertSame('4000.00', $summary['collections']['total']);
        $this->assertSame(1, $summary['collections']['payment_count']);
        $this->assertSame('cash', $summary['collections']['by_method'][0]['method']);
    }
}
