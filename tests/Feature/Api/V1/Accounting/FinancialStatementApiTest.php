<?php

namespace Tests\Feature\Api\V1\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\VoucherType;
use App\Models\Invoice;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class FinancialStatementApiTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();

        $posting = app(PostingService::class);
        $this->postManual([['1131', '50000', '0'], ['3100', '0', '50000']], '2026-07-05', VoucherType::Receipt, 'Capital introduced');
        $this->invoice = $this->makeInvoice('12000.00', '2026-12-01');
        $posting->postInvoice($this->invoice);
        $posting->postPayment($this->makePayment($this->invoice, '5000.00', '2026-12-05', PaymentMethod::Cash));
        $posting->postExpense($this->makePaidExpense('1500.00', '2026-12-03', '5100'));
        $posting->postExpense($this->makeUnpaidExpense('2000.00', '2026-12-02', '5300'));
        Auth::logout();
    }

    /** @return array<string, array{0: string}> */
    public static function statements(): array
    {
        return array_combine(
            ['trial-balance', 'general-ledger', 'cash-book', 'bank-book', 'income-statement', 'balance-sheet', 'cash-flow', 'receivables', 'payables'],
            array_map(fn (string $key): array => [$key], ['trial-balance', 'general-ledger', 'cash-book', 'bank-book', 'income-statement', 'balance-sheet', 'cash-flow', 'receivables', 'payables']),
        );
    }

    public function test_guests_and_unauthorized_users_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/financial-statements/trial-balance'), 401);
        $this->assertApiError($this->getJson('/api/v1/accounting/income-summary'), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/trial-balance'), 403);
        $this->assertApiError($this->getJson('/api/v1/accounting/income-summary'), 403);
    }

    #[DataProvider('statements')]
    public function test_every_statement_is_available_as_json(string $statement): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiSuccess($this->getJson("/api/v1/financial-statements/{$statement}"))
            ->assertJsonStructure(['success', 'message', 'data']);
    }

    #[DataProvider('statements')]
    public function test_every_statement_renders_as_pdf_and_xlsx(string $statement): void
    {
        $this->actingAsRole('Accountant');

        $pdf = $this->get("/api/v1/financial-statements/{$statement}?format=pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline; filename=', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $xlsx = $this->get("/api/v1/financial-statements/{$statement}?format=xlsx");
        $xlsx->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $xlsx->baseResponse);
        $this->assertStringContainsString('attachment; filename=', (string) $xlsx->headers->get('Content-Disposition'));
        $this->assertGreaterThan(1, IOFactory::load($xlsx->baseResponse->getFile()->getPathname())->getActiveSheet()->getHighestRow());
    }

    public function test_trial_balance_json_and_spreadsheet_contents(): void
    {
        $this->actingAsRole('Accountant');

        $json = $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/trial-balance?as_of=2026-12-15'));
        $json->assertJsonPath('data.as_of', '2026-12-15')
            ->assertJsonPath('data.is_balanced', true)
            ->assertJsonPath('data.totals.debit', '64000.00')
            ->assertJsonPath('data.totals.credit', '64000.00');

        $xlsx = $this->get('/api/v1/financial-statements/trial-balance?format=xlsx');
        $sheet = IOFactory::load($xlsx->baseResponse->getFile()->getPathname())->getActiveSheet();
        $values = collect($sheet->toArray())->flatten()->filter()->map(fn ($value) => (string) $value)->all();
        $this->assertContains('Cash in Hand', $values);
        $this->assertContains('Accounts Receivable - Students', $values);
    }

    public function test_pdf_and_xlsx_need_print_and_export_permissions(): void
    {
        $this->actingAsUserWithPermissions(['financial_reports.view']);

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/balance-sheet'));
        $this->assertApiError($this->getJson('/api/v1/financial-statements/balance-sheet?format=pdf'), 403);
        $this->assertApiError($this->getJson('/api/v1/financial-statements/balance-sheet?format=xlsx'), 403);

        $this->actingAsUserWithPermissions(['financial_reports.view', 'financial_reports.print']);
        $this->get('/api/v1/financial-statements/balance-sheet?format=pdf&download=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/balance-sheet?format=xlsx'), 403);
    }

    public function test_filters_are_validated_and_applied(): void
    {
        $this->actingAsRole('Manager');

        $this->assertApiError($this->getJson('/api/v1/financial-statements/income-statement?from=2026-12-10&to=2026-12-01'), 422)
            ->assertJsonValidationErrors('to');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/trial-balance?format=csv'), 422)
            ->assertJsonValidationErrors('format');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/general-ledger?account_id=999999'), 422)
            ->assertJsonValidationErrors('account_id');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/cash-book?account_id='.$this->account('1131')->id), 422)
            ->assertJsonValidationErrors('account_id');
        $this->assertApiError($this->getJson('/api/v1/financial-statements/profit-and-loss'), 404);

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/income-statement?from=2026-12-01&to=2026-12-31'))
            ->assertJsonPath('data.from', '2026-12-01')
            ->assertJsonPath('data.income.total', '12000.00')
            ->assertJsonPath('data.expenses.total', '3500.00')
            ->assertJsonPath('data.net_profit', '8500.00');

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/general-ledger?from=2026-12-01&to=2026-12-15&account_id='.$this->account('1110')->id))
            ->assertJsonPath('data.account.code', '1110')
            ->assertJsonPath('data.accounts.0.closing_balance', '3500.00');

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/receivables?student_id='.$this->invoice->student_id))
            ->assertJsonPath('data.student_id', $this->invoice->student_id)
            ->assertJsonPath('data.totals.balance_due', '7000.00')
            ->assertJsonPath('data.reconciliation.is_reconciled', true);

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/payables'))
            ->assertJsonPath('data.totals.amount', '2000.00')
            ->assertJsonPath('data.reconciliation.is_reconciled', true);

        $this->assertApiSuccess($this->getJson('/api/v1/financial-statements/balance-sheet?as_of=2026-12-15'))
            ->assertJsonPath('data.is_balanced', true);
    }

    public function test_income_summary(): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiSuccess($this->getJson('/api/v1/accounting/income-summary?from=2026-12-01&to=2026-12-31'))
            ->assertJsonPath('data.income.course_fee_income', '12000.00')
            ->assertJsonPath('data.income.total_income', '12000.00')
            ->assertJsonPath('data.collections.total', '5000.00')
            ->assertJsonPath('data.collections.payment_count', 1);

        $this->assertApiError($this->getJson('/api/v1/accounting/income-summary?from=2026-12-31&to=2026-12-01'), 422);
    }
}
