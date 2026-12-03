<?php

namespace App\Services\Accounting;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Enums\JournalStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Installment;
use App\Models\Invoice;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial statements computed from the ledger (docs/ARCHITECTURE.md §7.8).
 *
 * The ledger is every line of entries with status posted OR reversed (a
 * reversal is itself a posted entry that offsets the original); drafts are
 * excluded. Sums are taken in whole paisa (SUM(ROUND(amount * 100))) so they
 * are exact on SQLite and MySQL alike, and every amount is returned as a
 * two-decimal string produced by App\Support\Money — never a float.
 *
 * Sign conventions: "net" = debit − credit; a "balance" is expressed on the
 * account's normal side (positive = normal: debit for assets and expenses,
 * credit for liabilities, equity and income), with a Dr/Cr side marker.
 * Date ranges default to the fiscal year to date (financial_year_start_month).
 */
class FinancialStatementService
{
    /** Aging buckets (days past due) used by receivables and payables. */
    public const array AGING_BUCKETS = [
        'current' => 'Current',
        'days_1_30' => '1–30 days',
        'days_31_60' => '31–60 days',
        'days_61_90' => '61–90 days',
        'days_over_90' => '90+ days',
    ];

    private const int CHUNK = 500;

    public function __construct(
        private readonly AccountingPeriodService $periods,
        private readonly AccountResolver $resolver,
    ) {}

    // ---------------------------------------------------------------------------------
    // Ledger primitives
    // ---------------------------------------------------------------------------------

    /**
     * Debit / credit totals per account over the ledger, optionally limited to
     * entries dated within [from, to] and to the given accounts.
     *
     * @param  list<int>|null  $accountIds
     * @return array<int, array{debit: string, credit: string}>
     */
    public function totalsByAccount(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null, ?array $accountIds = null): array
    {
        if ($accountIds === []) {
            return [];
        }

        $rows = $this->ledgerQuery($from === null ? null : $this->date($from), $to === null ? null : $this->date($to))
            ->when($accountIds !== null, fn (QueryBuilder $query) => $query->whereIn('jl.account_id', $accountIds))
            ->groupBy('jl.account_id')
            ->select('jl.account_id')
            ->selectRaw('SUM(ROUND(jl.debit * 100)) as debit_cents')
            ->selectRaw('SUM(ROUND(jl.credit * 100)) as credit_cents')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->account_id] = [
                'debit' => self::fromCents($row->debit_cents),
                'credit' => self::fromCents($row->credit_cents),
            ];
        }

        return $totals;
    }

    /**
     * Ledger balance of an account on its normal side (positive = normal side),
     * for entries dated within [from, asOf] (unbounded when null). A group
     * account returns the sum of all its descendant posting accounts.
     */
    public function accountBalance(Account|int $account, CarbonInterface|string|null $asOf = null, CarbonInterface|string|null $from = null): string
    {
        $all = $this->allAccounts();
        $root = $this->findAccount($account, $all);
        $scope = $this->postingAccountsUnder($root, $all);
        $totals = $this->totalsByAccount($from, $asOf, $scope->keys()->all());

        $net = Money::sum($scope->map(fn (Account $item): string => $this->net($totals[$item->id] ?? null)));

        return $this->natural($root->type, $net);
    }

    // ---------------------------------------------------------------------------------
    // Statements
    // ---------------------------------------------------------------------------------

    /**
     * Trial balance as of a date: every posting account with a non-zero
     * balance (all active posting accounts with $includeZero), its balance in
     * the debit or credit column; the column totals are equal.
     *
     * @return array<string, mixed>
     */
    public function trialBalance(CarbonInterface|string|null $asOf = null, bool $includeZero = false): array
    {
        $asOf = $this->date($asOf ?? today());
        $totals = $this->totalsByAccount(null, $asOf);

        $rows = [];
        $debitTotal = Money::zero();
        $creditTotal = Money::zero();

        foreach ($this->allAccounts() as $account) {
            if ($account->is_group) {
                continue;
            }

            $net = $this->net($totals[$account->id] ?? null);
            if (Money::isZero($net) && ! ($includeZero && $account->is_active)) {
                continue;
            }

            $debit = Money::isPositive($net) ? $net : Money::zero();
            $credit = Money::isNegative($net) ? Money::abs($net) : Money::zero();
            $debitTotal = Money::add($debitTotal, $debit);
            $creditTotal = Money::add($creditTotal, $credit);

            $rows[] = [...$this->accountInfo($account), 'debit' => $debit, 'credit' => $credit];
        }

        return [
            'as_of' => $asOf->toDateString(),
            'accounts' => $rows,
            'totals' => [
                'debit' => $debitTotal,
                'credit' => $creditTotal,
                'difference' => Money::sub($debitTotal, $creditTotal),
            ],
            'is_balanced' => Money::eq($debitTotal, $creditTotal),
        ];
    }

    /**
     * General ledger for [from, to]: per account the opening balance (entries
     * before `from`), each line with its counter accounts and running balance,
     * the period totals and the closing balance. Without an account every
     * posting account with an opening balance or movements is included; a
     * group account expands to its descendant posting accounts.
     *
     * @return array<string, mixed>
     */
    public function generalLedger(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null, Account|int|null $account = null): array
    {
        [$from, $to] = $this->range($from, $to);
        $all = $this->allAccounts();

        $root = $account === null ? null : $this->findAccount($account, $all);
        $scope = $root === null ? $all->reject(fn (Account $item): bool => $item->is_group) : $this->postingAccountsUnder($root, $all);
        $sections = $this->ledgerSections($scope, $from, $to, $root === null || $root->is_group);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'account' => $root === null ? null : $this->accountInfo($root),
            'accounts' => $sections,
            'totals' => [
                'debit' => Money::sum(array_column($sections, 'total_debit')),
                'credit' => Money::sum(array_column($sections, 'total_credit')),
            ],
        ];
    }

    /**
     * Cash book: ledger of the cash accounts (sub-type cash) with running balances.
     *
     * @return array<string, mixed>
     */
    public function cashBook(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null, Account|int|null $account = null): array
    {
        return $this->book([AccountSubType::Cash], 'cash', $from, $to, $account);
    }

    /**
     * Bank book: ledger of the bank and mobile wallet accounts with running balances.
     *
     * @return array<string, mixed>
     */
    public function bankBook(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null, Account|int|null $account = null): array
    {
        return $this->book([AccountSubType::Bank, AccountSubType::MobileWallet], 'bank or mobile wallet', $from, $to, $account);
    }

    /**
     * Income statement for [from, to]: income accounts (credit − debit), contra
     * income such as 4900 Fee Adjustments & Waivers shown as a deduction
     * (debit − credit), expense accounts (debit − credit) and the net profit.
     *
     * @return array<string, mixed>
     */
    public function incomeStatement(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null): array
    {
        [$from, $to] = $this->range($from, $to);
        $totals = $this->totalsByAccount($from, $to);

        $income = [];
        $deductions = [];
        $expenses = [];

        foreach ($this->allAccounts() as $account) {
            $total = $totals[$account->id] ?? null;
            if ($account->is_group || $total === null) {
                continue;
            }

            if ($account->type === AccountType::Income) {
                if ($account->sub_type === AccountSubType::ContraIncome) {
                    $amount = Money::sub($total['debit'], $total['credit']);
                    if (! Money::isZero($amount)) {
                        $deductions[] = [...$this->accountInfo($account), 'amount' => $amount];
                    }
                } else {
                    $amount = Money::sub($total['credit'], $total['debit']);
                    if (! Money::isZero($amount)) {
                        $income[] = [...$this->accountInfo($account), 'amount' => $amount];
                    }
                }
            } elseif ($account->type === AccountType::Expense) {
                $amount = Money::sub($total['debit'], $total['credit']);
                if (! Money::isZero($amount)) {
                    $expenses[] = [...$this->accountInfo($account), 'amount' => $amount];
                }
            }
        }

        $grossIncome = Money::sum(array_column($income, 'amount'));
        $totalDeductions = Money::sum(array_column($deductions, 'amount'));
        $netRevenue = Money::sub($grossIncome, $totalDeductions);
        $totalExpenses = Money::sum(array_column($expenses, 'amount'));
        $netProfit = Money::sub($netRevenue, $totalExpenses);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'income' => ['accounts' => $income, 'total' => $grossIncome],
            'deductions' => ['accounts' => $deductions, 'total' => $totalDeductions],
            'net_revenue' => $netRevenue,
            'expenses' => ['accounts' => $expenses, 'total' => $totalExpenses],
            'net_profit' => $netProfit,
            'is_profit' => ! Money::isNegative($netProfit),
        ];
    }

    /**
     * Balance sheet as of a date. Equity includes the unclosed profit of prior
     * fiscal years and the current fiscal year's earnings (Σincome − Σexpense),
     * so that Assets = Liabilities + Equity.
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(CarbonInterface|string|null $asOf = null, bool $includeZero = false): array
    {
        $asOf = $this->date($asOf ?? today());
        $fiscalYearStart = $this->periods->fiscalYearStart($asOf);
        $totals = $this->totalsByAccount(null, $asOf);

        $sections = [
            'assets' => ['current' => [], 'non_current' => []],
            'liabilities' => ['current' => [], 'non_current' => []],
            'equity' => [],
        ];

        foreach ($this->allAccounts() as $account) {
            if ($account->is_group || ! in_array($account->type, [AccountType::Asset, AccountType::Liability, AccountType::Equity], true)) {
                continue;
            }

            $balance = $this->natural($account->type, $this->net($totals[$account->id] ?? null));
            if (Money::isZero($balance) && ! ($includeZero && $account->is_active)) {
                continue;
            }

            $row = [...$this->accountInfo($account), 'amount' => $balance];

            match ($account->type) {
                AccountType::Asset => $sections['assets'][$account->sub_type === AccountSubType::FixedAsset ? 'non_current' : 'current'][] = $row,
                AccountType::Liability => $sections['liabilities'][$account->sub_type === AccountSubType::LongTermLiability ? 'non_current' : 'current'][] = $row,
                default => $sections['equity'][] = $row,
            };
        }

        $currentAssets = Money::sum(array_column($sections['assets']['current'], 'amount'));
        $nonCurrentAssets = Money::sum(array_column($sections['assets']['non_current'], 'amount'));
        $totalAssets = Money::add($currentAssets, $nonCurrentAssets);

        $currentLiabilities = Money::sum(array_column($sections['liabilities']['current'], 'amount'));
        $nonCurrentLiabilities = Money::sum(array_column($sections['liabilities']['non_current'], 'amount'));
        $totalLiabilities = Money::add($currentLiabilities, $nonCurrentLiabilities);

        $equityAccounts = Money::sum(array_column($sections['equity'], 'amount'));
        $priorEarnings = $this->profit(null, $fiscalYearStart->subDay());
        $currentEarnings = $this->profit($fiscalYearStart, $asOf);
        $totalEquity = Money::add($equityAccounts, $priorEarnings, $currentEarnings);
        $liabilitiesAndEquity = Money::add($totalLiabilities, $totalEquity);
        $difference = Money::sub($totalAssets, $liabilitiesAndEquity);

        return [
            'as_of' => $asOf->toDateString(),
            'fiscal_year_start' => $fiscalYearStart->toDateString(),
            'assets' => [
                'current' => ['accounts' => $sections['assets']['current'], 'total' => $currentAssets],
                'non_current' => ['accounts' => $sections['assets']['non_current'], 'total' => $nonCurrentAssets],
                'total' => $totalAssets,
            ],
            'liabilities' => [
                'current' => ['accounts' => $sections['liabilities']['current'], 'total' => $currentLiabilities],
                'non_current' => ['accounts' => $sections['liabilities']['non_current'], 'total' => $nonCurrentLiabilities],
                'total' => $totalLiabilities,
            ],
            'equity' => [
                'accounts' => $sections['equity'],
                'accounts_total' => $equityAccounts,
                'prior_years_earnings' => $priorEarnings,
                'current_year_earnings' => $currentEarnings,
                'total' => $totalEquity,
            ],
            'total_liabilities_and_equity' => $liabilitiesAndEquity,
            'difference' => $difference,
            'is_balanced' => Money::isZero($difference),
        ];
    }

    /**
     * Cash flow statement (direct method) for [from, to]. Every ledger entry
     * touching a cash, bank or mobile wallet account contributes, per counter
     * (non-cash) line, credit − debit of that line: receipts are inflows,
     * payments outflows; transfers between cash accounts net to nothing.
     * Counter accounts are classified as operating (income, expenses,
     * receivables, payables, tax, other current items), investing (fixed
     * assets) or financing (equity, long-term liabilities).
     * Opening cash + net change = closing cash (cross-checked with the ledger).
     *
     * @return array<string, mixed>
     */
    public function cashFlow(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null): array
    {
        [$from, $to] = $this->range($from, $to);
        $all = $this->allAccounts();
        $cashAccounts = $all->filter(fn (Account $account): bool => ! $account->is_group && $account->isCashLike());
        $cashIds = $cashAccounts->keys()->map(fn (mixed $id): int => (int) $id)->values()->all();

        $openingTotals = $this->totalsByAccount(null, $from->subDay(), $cashIds);
        $closingTotals = $this->totalsByAccount(null, $to, $cashIds);

        $categories = [
            'operating' => ['label' => 'Operating activities', 'items' => []],
            'investing' => ['label' => 'Investing activities', 'items' => []],
            'financing' => ['label' => 'Financing activities', 'items' => []],
        ];

        $rows = $cashIds === [] ? collect() : $this->ledgerQuery($from, $to)
            ->whereIn('jl.journal_entry_id', fn (QueryBuilder $query) => $query
                ->select('cl.journal_entry_id')
                ->from('journal_lines as cl')
                ->whereIn('cl.account_id', $cashIds))
            ->whereNotIn('jl.account_id', $cashIds)
            ->groupBy('jl.account_id')
            ->select('jl.account_id')
            ->selectRaw('SUM(ROUND(jl.debit * 100)) as debit_cents')
            ->selectRaw('SUM(ROUND(jl.credit * 100)) as credit_cents')
            ->get();

        foreach ($rows as $row) {
            $account = $all->get((int) $row->account_id);
            if ($account === null) {
                continue;
            }

            $inflow = self::fromCents($row->credit_cents);
            $outflow = self::fromCents($row->debit_cents);
            $categories[$this->cashFlowCategory($account)]['items'][] = [
                ...$this->accountInfo($account),
                'inflow' => $inflow,
                'outflow' => $outflow,
                'net' => Money::sub($inflow, $outflow),
            ];
        }

        foreach ($categories as $key => $category) {
            usort($category['items'], fn (array $a, array $b): int => strcmp($a['code'], $b['code']));
            $categories[$key] = [
                ...$category,
                'inflow' => Money::sum(array_column($category['items'], 'inflow')),
                'outflow' => Money::sum(array_column($category['items'], 'outflow')),
                'net' => Money::sum(array_column($category['items'], 'net')),
            ];
        }

        $accounts = [];
        foreach ($cashAccounts as $account) {
            $opening = $this->net($openingTotals[$account->id] ?? null);
            $closing = $this->net($closingTotals[$account->id] ?? null);
            if (Money::isZero($opening) && Money::isZero($closing) && ! $account->is_active) {
                continue;
            }

            $accounts[] = [...$this->accountInfo($account), 'opening_balance' => $opening, 'closing_balance' => $closing];
        }

        $openingBalance = Money::sum(array_column($accounts, 'opening_balance'));
        $ledgerClosing = Money::sum(array_column($accounts, 'closing_balance'));
        $netChange = Money::add($categories['operating']['net'], $categories['investing']['net'], $categories['financing']['net']);
        $closingBalance = Money::add($openingBalance, $netChange);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening_balance' => $openingBalance,
            'operating' => $categories['operating'],
            'investing' => $categories['investing'],
            'financing' => $categories['financing'],
            'net_change' => $netChange,
            'closing_balance' => $closingBalance,
            'ledger_closing_balance' => $ledgerClosing,
            'is_reconciled' => Money::eq($closingBalance, $ledgerClosing),
            'cash_accounts' => $accounts,
        ];
    }

    /**
     * Accounts receivable aging (as of today) of unpaid and partially paid
     * invoices, grouped by student. Each invoice's balance is aged by the due
     * dates of its open installments (oldest first, capped at the balance);
     * any unscheduled remainder — or the whole balance without installments —
     * is aged by the invoice due date (or invoice date). The total is
     * reconciled against the ledger balance of 1150 Accounts Receivable
     * (restricted to the student's lines when filtered by student).
     *
     * @return array<string, mixed>
     */
    public function receivables(?int $studentId = null): array
    {
        $today = $this->date(today());

        $invoices = Invoice::query()
            ->outstanding()
            ->where('balance_due', '>', 0)
            ->when($studentId !== null, fn ($query) => $query->where('student_id', $studentId))
            ->with([
                'student' => fn ($query) => $query->withTrashed()->select(['id', 'student_code', 'name', 'phone']),
                'course' => fn ($query) => $query->withTrashed()->select(['id', 'code', 'name']),
                'installments' => fn ($query) => $query->open()->orderBy('due_date')->orderBy('installment_no'),
            ])
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();

        $students = [];

        foreach ($invoices as $invoice) {
            $buckets = self::emptyBuckets();
            $left = Money::of($invoice->balance_due);
            $daysOverdue = 0;

            foreach ($invoice->installments as $installment) {
                /** @var Installment $installment */
                if (! Money::isPositive($left)) {
                    break;
                }

                $amount = Money::min($installment->remaining_amount, $left);
                if (! Money::isPositive($amount)) {
                    continue;
                }

                [$bucket, $days] = $this->bucketFor($installment->due_date, $today);
                $buckets[$bucket] = Money::add($buckets[$bucket], $amount);
                $daysOverdue = max($daysOverdue, $days);
                $left = Money::sub($left, $amount);
            }

            if (Money::isPositive($left)) {
                [$bucket, $days] = $this->bucketFor($invoice->due_date ?? $invoice->invoice_date, $today);
                $buckets[$bucket] = Money::add($buckets[$bucket], $left);
                $daysOverdue = max($daysOverdue, $days);
            }

            $key = $invoice->student_id;
            $students[$key] ??= [
                'student' => [
                    'id' => $invoice->student_id,
                    'student_code' => $invoice->student?->student_code,
                    'name' => $invoice->student?->name,
                    'phone' => $invoice->student?->phone,
                ],
                'invoices' => [],
            ];

            $students[$key]['invoices'][] = [
                'invoice_id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'invoice_date' => $invoice->invoice_date->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'course' => $invoice->course === null ? null : ['id' => $invoice->course->id, 'code' => $invoice->course->code, 'name' => $invoice->course->name],
                'total_amount' => Money::of($invoice->total_amount),
                'paid_amount' => Money::of($invoice->paid_amount),
                'balance_due' => Money::of($invoice->balance_due),
                'days_overdue' => $daysOverdue,
                'buckets' => $buckets,
            ];
        }

        $groups = [];
        foreach ($students as $group) {
            $group['totals'] = $this->sumBuckets(array_column($group['invoices'], 'buckets'));
            $group['balance_due'] = Money::sum(array_column($group['invoices'], 'balance_due'));
            $groups[] = $group;
        }
        usort($groups, fn (array $a, array $b): int => strcasecmp((string) $a['student']['name'], (string) $b['student']['name']));

        $total = Money::sum(array_column($groups, 'balance_due'));
        $account = $this->resolver->byKey('receivable');
        $ledger = $this->ledgerNet($account->id, $studentId);

        return [
            'as_of' => $today->toDateString(),
            'student_id' => $studentId,
            'buckets' => self::AGING_BUCKETS,
            'students' => $groups,
            'totals' => [...$this->sumBuckets(array_column($groups, 'totals')), 'balance_due' => $total],
            'invoice_count' => $invoices->count(),
            'reconciliation' => [
                'account' => $this->accountInfo($account),
                'ledger_balance' => $ledger,
                'report_total' => $total,
                'difference' => Money::sub($total, $ledger),
                'is_reconciled' => Money::eq($total, $ledger),
            ],
        ];
    }

    /**
     * Accounts payable (as of today): approved, unpaid expenses grouped by
     * vendor and aged by expense date, reconciled against the ledger balance of
     * 2110 Accounts Payable.
     *
     * @return array<string, mixed>
     */
    public function payables(): array
    {
        $today = $this->date(today());

        $expenses = Expense::query()
            ->approved()
            ->unpaid()
            ->with(['category' => fn ($query) => $query->withTrashed()->select(['id', 'name'])])
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();

        $vendors = [];
        foreach ($expenses as $expense) {
            $name = trim((string) $expense->vendor);
            $key = $name === '' ? '' : mb_strtolower($name);
            [$bucket, $days] = $this->bucketFor($expense->expense_date, $today);
            $buckets = self::emptyBuckets();
            $buckets[$bucket] = Money::of($expense->amount);

            $vendors[$key] ??= ['vendor' => $name === '' ? null : $name, 'expenses' => []];
            $vendors[$key]['expenses'][] = [
                'expense_id' => $expense->id,
                'expense_no' => $expense->expense_no,
                'expense_date' => $expense->expense_date->toDateString(),
                'title' => $expense->title,
                'category' => $expense->category?->name,
                'reference_no' => $expense->reference_no,
                'amount' => Money::of($expense->amount),
                'age_days' => $days,
                'buckets' => $buckets,
            ];
        }

        $groups = [];
        foreach ($vendors as $group) {
            $group['totals'] = $this->sumBuckets(array_column($group['expenses'], 'buckets'));
            $group['amount'] = Money::sum(array_column($group['expenses'], 'amount'));
            $groups[] = $group;
        }
        usort($groups, fn (array $a, array $b): int => $a['vendor'] === null ? 1 : ($b['vendor'] === null ? -1 : strcasecmp($a['vendor'], $b['vendor'])));

        $total = Money::sum(array_column($groups, 'amount'));
        $account = $this->resolver->byKey('payable');
        $ledger = Money::negate($this->ledgerNet($account->id));

        return [
            'as_of' => $today->toDateString(),
            'buckets' => self::AGING_BUCKETS,
            'vendors' => $groups,
            'totals' => [...$this->sumBuckets(array_column($groups, 'totals')), 'amount' => $total],
            'expense_count' => $expenses->count(),
            'reconciliation' => [
                'account' => $this->accountInfo($account),
                'ledger_balance' => $ledger,
                'report_total' => $total,
                'difference' => Money::sub($total, $ledger),
                'is_reconciled' => Money::eq($total, $ledger),
            ],
        ];
    }

    /**
     * Income and collections summary for [from, to]: course fee income, fee
     * adjustments (contra income, a deduction), service income, other income
     * and total income from the ledger; completed collections split into
     * installment collections (amounts allocated to installments) and
     * full / initial payments (the rest), with a per-method breakdown.
     *
     * @return array<string, mixed>
     */
    public function incomeSummary(CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null): array
    {
        [$from, $to] = $this->range($from, $to);
        $totals = $this->totalsByAccount($from, $to);

        $course = Money::zero();
        $adjustments = Money::zero();
        $service = Money::zero();
        $total = Money::zero();

        foreach ($this->allAccounts() as $account) {
            $sums = $totals[$account->id] ?? null;
            if ($account->is_group || $sums === null || $account->type !== AccountType::Income) {
                continue;
            }

            $amount = Money::sub($sums['credit'], $sums['debit']);
            $total = Money::add($total, $amount);

            match ($account->sub_type) {
                AccountSubType::CourseIncome => $course = Money::add($course, $amount),
                AccountSubType::ContraIncome => $adjustments = Money::sub($adjustments, $amount),
                AccountSubType::ServiceIncome => $service = Money::add($service, $amount),
                default => null,
            };
        }

        $netCourse = Money::sub($course, $adjustments);
        $other = Money::sub(Money::sub($total, $netCourse), $service);

        $range = [$from->toDateString(), $to->toDateString()];
        $byMethod = DB::table('payments')
            ->where('status', PaymentStatus::Completed->value)
            ->whereBetween('payment_date', $range)
            ->groupBy('payment_method')
            ->select('payment_method')
            ->selectRaw('COUNT(*) as payment_count')
            ->selectRaw('SUM(ROUND(amount * 100)) as amount_cents')
            ->get();

        $methods = [];
        $collected = Money::zero();
        $count = 0;
        foreach (PaymentMethod::cases() as $method) {
            $row = $byMethod->firstWhere('payment_method', $method->value);
            $amount = $row === null ? Money::zero() : self::fromCents($row->amount_cents);
            $methodCount = $row === null ? 0 : (int) $row->payment_count;
            $collected = Money::add($collected, $amount);
            $count += $methodCount;
            $methods[] = ['method' => $method->value, 'label' => $method->label(), 'amount' => $amount, 'count' => $methodCount];
        }

        $allocated = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->where('p.status', PaymentStatus::Completed->value)
            ->whereBetween('p.payment_date', $range)
            ->selectRaw('SUM(ROUND(pa.amount * 100)) as amount_cents')
            ->first();
        $installments = self::fromCents($allocated?->amount_cents);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'income' => [
                'course_fee_income' => $course,
                'fee_adjustments' => $adjustments,
                'net_course_fee_income' => $netCourse,
                'service_income' => $service,
                'other_income' => $other,
                'total_income' => $total,
            ],
            'collections' => [
                'total' => $collected,
                'installment_collections' => $installments,
                'full_and_initial_payments' => Money::sub($collected, $installments),
                'payment_count' => $count,
                'by_method' => $methods,
            ],
        ];
    }

    // ---------------------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------------------

    /** Ledger lines (posted + reversed entries) joined to their entries, optionally date-bounded. */
    private function ledgerQuery(?CarbonImmutable $from, ?CarbonImmutable $to): QueryBuilder
    {
        return DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->whereIn('je.status', array_map(fn (JournalStatus $status): string => $status->value, JournalStatus::ledgerStatuses()))
            ->when($from !== null, fn (QueryBuilder $query) => $query->where('je.entry_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (QueryBuilder $query) => $query->where('je.entry_date', '<=', $to->toDateString()));
    }

    /** All-time ledger net (debit − credit) of one account, optionally for one student's lines. */
    private function ledgerNet(int $accountId, ?int $studentId = null): string
    {
        $row = $this->ledgerQuery(null, null)
            ->where('jl.account_id', $accountId)
            ->when($studentId !== null, fn (QueryBuilder $query) => $query->where('jl.student_id', $studentId))
            ->selectRaw('SUM(ROUND(jl.debit * 100)) as debit_cents')
            ->selectRaw('SUM(ROUND(jl.credit * 100)) as credit_cents')
            ->first();

        return Money::sub(self::fromCents($row?->debit_cents), self::fromCents($row?->credit_cents));
    }

    /** Profit (Σincome − Σexpense) for entries dated within [from, to] (unbounded when null). */
    private function profit(?CarbonImmutable $from, ?CarbonImmutable $to): string
    {
        $totals = $this->totalsByAccount($from, $to);
        $profit = Money::zero();

        foreach ($this->allAccounts() as $account) {
            $sums = $totals[$account->id] ?? null;
            if ($sums === null) {
                continue;
            }

            if ($account->type === AccountType::Income) {
                $profit = Money::add($profit, Money::sub($sums['credit'], $sums['debit']));
            } elseif ($account->type === AccountType::Expense) {
                $profit = Money::sub($profit, Money::sub($sums['debit'], $sums['credit']));
            }
        }

        return $profit;
    }

    /**
     * @param  list<AccountSubType>  $subTypes
     * @return array<string, mixed>
     */
    private function book(array $subTypes, string $kind, CarbonInterface|string|null $from, CarbonInterface|string|null $to, Account|int|null $account): array
    {
        [$from, $to] = $this->range($from, $to);
        $all = $this->allAccounts();
        $scope = $all->filter(fn (Account $item): bool => ! $item->is_group && in_array($item->sub_type, $subTypes, true));

        $selected = null;
        if ($account !== null) {
            $selected = $this->findAccount($account, $all);
            if (! $scope->has($selected->id)) {
                throw new BusinessRuleException(
                    "The selected account is not a {$kind} account.",
                    422,
                    ['account_id' => ["The selected account is not a {$kind} account."]],
                );
            }

            $scope = $scope->only([$selected->id]);
        }

        $sections = $this->ledgerSections($scope, $from, $to, $selected === null);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'account' => $selected === null ? null : $this->accountInfo($selected),
            'accounts' => $sections,
            'summary' => [
                'opening_balance' => Money::sum(array_column($sections, 'opening_balance')),
                'receipts' => Money::sum(array_column($sections, 'total_debit')),
                'payments' => Money::sum(array_column($sections, 'total_credit')),
                'closing_balance' => Money::sum(array_column($sections, 'closing_balance')),
            ],
        ];
    }

    /**
     * Ledger sections (opening, lines with running balance, totals, closing) for each account in scope.
     *
     * @param  Collection<int, Account>  $scope
     * @return list<array<string, mixed>>
     */
    private function ledgerSections(Collection $scope, CarbonImmutable $from, CarbonImmutable $to, bool $skipEmpty): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $ids = $scope->keys()->map(fn (mixed $id): int => (int) $id)->values()->all();
        $opening = $this->totalsByAccount(null, $from->subDay(), $ids);

        $lines = $this->ledgerQuery($from, $to)
            ->whereIn('jl.account_id', $ids)
            ->leftJoin('students as s', 's.id', '=', 'jl.student_id')
            ->orderBy('je.entry_date')
            ->orderBy('je.id')
            ->orderBy('jl.line_no')
            ->get([
                'jl.id', 'jl.journal_entry_id', 'jl.account_id', 'jl.debit', 'jl.credit', 'jl.description', 'jl.student_id',
                's.student_code', 's.name as student_name',
                'je.voucher_no', 'je.voucher_type', 'je.entry_date', 'je.reference', 'je.narration', 'je.status', 'je.reversal_of_id',
            ]);

        $counterLines = $this->entryLines($lines->pluck('journal_entry_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all());
        $byAccount = $lines->groupBy(fn (object $line): int => (int) $line->account_id);

        $sections = [];
        foreach ($scope as $account) {
            $openingNet = $this->net($opening[$account->id] ?? null);
            $accountLines = $byAccount->get($account->id, collect());

            if ($skipEmpty && Money::isZero($openingNet) && $accountLines->isEmpty()) {
                continue;
            }

            $running = $openingNet;
            $debitTotal = Money::zero();
            $creditTotal = Money::zero();
            $rows = [];

            foreach ($accountLines as $line) {
                $debit = Money::of($line->debit);
                $credit = Money::of($line->credit);
                $running = Money::add($running, Money::sub($debit, $credit));
                $debitTotal = Money::add($debitTotal, $debit);
                $creditTotal = Money::add($creditTotal, $credit);

                $rows[] = [
                    'line_id' => (int) $line->id,
                    'journal_entry_id' => (int) $line->journal_entry_id,
                    'voucher_no' => $line->voucher_no,
                    'voucher_type' => $line->voucher_type,
                    'entry_date' => substr((string) $line->entry_date, 0, 10),
                    'reference' => $line->reference,
                    'narration' => $line->narration,
                    'description' => $line->description,
                    'particulars' => $this->particulars($counterLines[(int) $line->journal_entry_id] ?? [], (int) $line->id, Money::isPositive($debit)),
                    'student' => $line->student_id === null ? null : [
                        'id' => (int) $line->student_id,
                        'student_code' => $line->student_code,
                        'name' => $line->student_name,
                    ],
                    'is_reversal' => $line->reversal_of_id !== null,
                    'debit' => $debit,
                    'credit' => $credit,
                    'balance' => $this->natural($account->type, $running),
                    'balance_side' => $this->side($running),
                ];
            }

            $sections[] = [
                'account' => $this->accountInfo($account),
                'opening_balance' => $this->natural($account->type, $openingNet),
                'opening_side' => $this->side($openingNet),
                'lines' => $rows,
                'total_debit' => $debitTotal,
                'total_credit' => $creditTotal,
                'closing_balance' => $this->natural($account->type, $running),
                'closing_side' => $this->side($running),
            ];
        }

        return $sections;
    }

    /**
     * Lines of the given entries (for "particulars"), keyed by entry id.
     *
     * @param  list<int>  $entryIds
     * @return array<int, list<array{line_id: int, label: string, is_debit: bool}>>
     */
    private function entryLines(array $entryIds): array
    {
        $result = [];

        foreach (array_chunk($entryIds, self::CHUNK) as $chunk) {
            $rows = DB::table('journal_lines as jl')
                ->join('accounts as a', 'a.id', '=', 'jl.account_id')
                ->whereIn('jl.journal_entry_id', $chunk)
                ->orderBy('jl.journal_entry_id')
                ->orderBy('jl.line_no')
                ->get(['jl.id', 'jl.journal_entry_id', 'jl.debit', 'a.code', 'a.name']);

            foreach ($rows as $row) {
                $result[(int) $row->journal_entry_id][] = [
                    'line_id' => (int) $row->id,
                    'label' => $row->code.' · '.$row->name,
                    'is_debit' => Money::isPositive($row->debit),
                ];
            }
        }

        return $result;
    }

    /**
     * Counter accounts of a line: the entry's lines on the opposite side (or,
     * failing that, every other line), as "code · name" labels.
     *
     * @param  list<array{line_id: int, label: string, is_debit: bool}>  $entryLines
     */
    private function particulars(array $entryLines, int $lineId, bool $isDebit): string
    {
        $others = array_values(array_filter($entryLines, fn (array $line): bool => $line['line_id'] !== $lineId));
        $opposite = array_values(array_filter($others, fn (array $line): bool => $line['is_debit'] !== $isDebit));

        return implode(', ', array_values(array_unique(array_column($opposite !== [] ? $opposite : $others, 'label'))));
    }

    private function cashFlowCategory(Account $account): string
    {
        return match (true) {
            $account->sub_type === AccountSubType::FixedAsset => 'investing',
            $account->type === AccountType::Equity, $account->sub_type === AccountSubType::LongTermLiability => 'financing',
            default => 'operating',
        };
    }

    /**
     * Aging bucket and days past due of an amount due on $due, as of $today.
     *
     * @return array{0: string, 1: int}
     */
    private function bucketFor(?CarbonInterface $due, CarbonImmutable $today): array
    {
        if ($due === null) {
            return ['current', 0];
        }

        $days = (int) round(CarbonImmutable::instance($due)->startOfDay()->diffInDays($today, false));

        return match (true) {
            $days <= 0 => ['current', 0],
            $days <= 30 => ['days_1_30', $days],
            $days <= 60 => ['days_31_60', $days],
            $days <= 90 => ['days_61_90', $days],
            default => ['days_over_90', $days],
        };
    }

    /** @return array<string, string> */
    private static function emptyBuckets(): array
    {
        return array_map(fn (): string => Money::zero(), self::AGING_BUCKETS);
    }

    /**
     * @param  list<array<string, string>>  $bucketSets
     * @return array<string, string>
     */
    private function sumBuckets(array $bucketSets): array
    {
        $totals = self::emptyBuckets();
        foreach (array_keys($totals) as $key) {
            $totals[$key] = Money::sum(array_column($bucketSets, $key));
        }

        return $totals;
    }

    /** @return Collection<int, Account> every account keyed by id, ordered by code */
    private function allAccounts(): Collection
    {
        return Account::query()->orderBy('code')->get()->keyBy('id')->toBase();
    }

    /** @param  Collection<int, Account>  $all */
    private function findAccount(Account|int $account, Collection $all): Account
    {
        $id = $account instanceof Account ? $account->getKey() : $account;
        $found = $all->get($id);

        if ($found === null) {
            throw new BusinessRuleException('The selected account does not exist.', 422, ['account_id' => ['The selected account does not exist.']]);
        }

        return $found;
    }

    /**
     * Posting (non-group) accounts at or below an account, keyed by id, in code order.
     *
     * @param  Collection<int, Account>  $all
     * @return Collection<int, Account>
     */
    private function postingAccountsUnder(Account $root, Collection $all): Collection
    {
        if (! $root->is_group) {
            return collect([$root->id => $root]);
        }

        $children = $all->groupBy(fn (Account $account): int => (int) $account->parent_id);
        $result = collect();
        $stack = [$root->id];
        $seen = [];

        while ($stack !== []) {
            $id = array_pop($stack);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            foreach ($children->get($id, collect()) as $child) {
                if ($child->is_group) {
                    $stack[] = $child->id;
                } else {
                    $result->put($child->id, $child);
                }
            }
        }

        return $result->sortBy('code');
    }

    /** @return array<string, mixed> */
    private function accountInfo(Account $account): array
    {
        return [
            'account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'label' => $account->code.' · '.$account->name,
            'type' => $account->type->value,
            'sub_type' => $account->sub_type?->value,
            'normal_balance' => $account->type->normalBalance(),
            'is_active' => $account->is_active,
        ];
    }

    /** @param  array{debit: string, credit: string}|null  $totals */
    private function net(?array $totals): string
    {
        return $totals === null ? Money::zero() : Money::sub($totals['debit'], $totals['credit']);
    }

    /** A debit-positive net expressed on the account type's normal side. */
    private function natural(AccountType $type, string $net): string
    {
        return $type->isDebitNormal() ? Money::of($net) : Money::negate($net);
    }

    /** "Dr" for a debit (positive) net, "Cr" for a credit net, "" for zero. */
    private function side(string $net): string
    {
        return match (Money::compare($net, 0)) {
            1 => 'Dr',
            -1 => 'Cr',
            default => '',
        };
    }

    /**
     * Normalized [from, to] range; `to` defaults to today and `from` to the
     * start of the fiscal year containing `to`.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(CarbonInterface|string|null $from, CarbonInterface|string|null $to): array
    {
        $to = $this->date($to ?? today());
        $from = $from === null ? $this->periods->fiscalYearStart($to) : $this->date($from);

        if ($from->greaterThan($to)) {
            throw new BusinessRuleException(
                'The start date must be on or before the end date.',
                422,
                ['from' => ['The start date must be on or before the end date.']],
            );
        }

        return [$from, $to];
    }

    private function date(CarbonInterface|string $date): CarbonImmutable
    {
        return ($date instanceof CarbonInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date))->startOfDay();
    }

    /** Whole-paisa SQL sum (int, float or numeric string; null for no rows) → "1250.00". */
    private static function fromCents(mixed $cents): string
    {
        if ($cents === null || $cents === '') {
            return Money::zero();
        }

        return Money::div(is_int($cents) || is_float($cents) ? $cents : (string) $cents, 100);
    }
}
