<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Accounting\FinancialStatementRequest;
use App\Services\Accounting\AccountingExporter;
use App\Services\Accounting\FinancialStatementService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Financial statements (docs/ARCHITECTURE.md §7.8). Every statement needs
 * financial_reports.view; ?format=pdf additionally needs financial_reports.print
 * and ?format=xlsx financial_reports.export.
 */
class FinancialStatementController extends ApiController
{
    public function __construct(
        private readonly FinancialStatementService $statements,
        private readonly AccountingExporter $exporter,
    ) {}

    /**
     * GET /financial-statements/{statement} — statement is one of
     * trial-balance, general-ledger, cash-book, bank-book, income-statement,
     * balance-sheet, cash-flow, receivables, payables.
     */
    public function show(FinancialStatementRequest $request, string $statement): JsonResponse|Response
    {
        $this->authorize('financial_reports.view');

        $format = $request->exportFormat();
        if ($format === 'pdf') {
            $this->authorize('financial_reports.print');
        } elseif ($format === 'xlsx') {
            $this->authorize('financial_reports.export');
        }

        $data = match ($statement) {
            'trial-balance' => $this->statements->trialBalance($request->asOf(), $request->includeZero()),
            'general-ledger' => $this->statements->generalLedger($request->from(), $request->to(), $request->accountId()),
            'cash-book' => $this->statements->cashBook($request->from(), $request->to(), $request->accountId()),
            'bank-book' => $this->statements->bankBook($request->from(), $request->to(), $request->accountId()),
            'income-statement' => $this->statements->incomeStatement($request->from(), $request->to()),
            'balance-sheet' => $this->statements->balanceSheet($request->asOf(), $request->includeZero()),
            'cash-flow' => $this->statements->cashFlow($request->from(), $request->to()),
            'receivables' => $this->statements->receivables($request->studentId()),
            'payables' => $this->statements->payables(),
        };

        if ($format !== 'json') {
            return $this->exporter->statement($statement, $data, $format, $request->download());
        }

        return $this->success($data);
    }

    /** GET /accounting/income-summary?from=&to= — income and collections overview (default: fiscal year to date). */
    public function incomeSummary(FinancialStatementRequest $request): JsonResponse
    {
        $this->authorize('financial_reports.view');

        return $this->success($this->statements->incomeSummary($request->from(), $request->to()));
    }
}
