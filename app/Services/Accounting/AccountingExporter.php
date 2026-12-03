<?php

namespace App\Services\Accounting;

use App\Enums\AccountType;
use App\Enums\JournalStatus;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\Documents\PdfService;
use App\Support\AmountInWords;
use App\Support\ExportResponder;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable / downloadable accounting documents:
 *  - financial statements (data from FinancialStatementService) as a PDF
 *    (pdf.accounting.statement) or an XLSX download (via ExportResponder);
 *  - journal vouchers as a PDF (pdf.accounting.voucher) with lines, totals,
 *    amount in words and prepared / checked / approved signatures.
 *
 * Statements are first "presented" as a list of blocks sharing one column
 * set, so the PDF and the spreadsheet always contain the same figures.
 */
class AccountingExporter
{
    /** Statement key => document title. */
    public const array STATEMENTS = [
        'trial-balance' => 'Trial Balance',
        'general-ledger' => 'General Ledger',
        'cash-book' => 'Cash Book',
        'bank-book' => 'Bank Book',
        'income-statement' => 'Income Statement',
        'balance-sheet' => 'Balance Sheet',
        'cash-flow' => 'Cash Flow Statement',
        'receivables' => 'Accounts Receivable Aging',
        'payables' => 'Accounts Payable Aging',
    ];

    public const array FORMATS = ['pdf', 'xlsx'];

    public function __construct(private readonly PdfService $pdf) {}

    /**
     * @param  array<string, mixed>  $data  the statement as returned by FinancialStatementService
     * @param  array<string, string>  $filters  extra applied filters to print (label => value)
     */
    public function statement(string $statement, array $data, string $format, bool $download = false, array $filters = []): Response
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("Unsupported statement format [{$format}].");
        }

        $document = $this->present($statement, $data);
        $document['filters'] = [...$document['filters'], ...$filters];

        if ($format === 'xlsx') {
            return $this->xlsx($document);
        }

        return $this->pdf->render('pdf.accounting.statement', [
            'title' => $document['title'],
            'subtitle' => $document['subtitle'],
            'filters' => $document['filters'],
            'columns' => $document['columns'],
            'blocks' => $this->formatBlocks($document['columns'], $document['blocks']),
            'summary' => array_map(fn (array $item): array => [
                'label' => $item['label'],
                'value' => $this->amount($item['value']),
                'emphasis' => $item['emphasis'] ?? false,
            ], $document['summary']),
            'notes' => $document['notes'],
        ], Str::slug($document['title']).'-'.$document['date'].'.pdf', $download, $document['orientation']);
    }

    /** Journal voucher PDF (inline, or attachment with $download). */
    public function voucher(JournalEntry $entry, bool $download = false): Response
    {
        $entry->loadMissing([
            'lines' => fn ($query) => $query->orderBy('line_no'),
            'lines.account:id,code,name',
            'lines.student' => fn ($query) => $query->withTrashed()->select(['id', 'student_code', 'name']),
            'period:id,name,fiscal_year',
            'creator:id,name',
            'postedBy:id,name',
            'reversalOf:id,voucher_no,entry_date',
            'reversedBy:id,voucher_no,entry_date',
        ]);

        $dateFormat = (string) setting('date_format', 'd M Y');
        $total = Money::of($entry->total_debit);

        $lines = $entry->lines->map(fn (JournalLine $line): array => [
            'line_no' => $line->line_no,
            'code' => $line->account?->code,
            'account' => $line->account?->name,
            'description' => $line->description,
            'student' => $line->student === null ? null : "{$line->student->name} ({$line->student->student_code})",
            'debit' => Money::isZero($line->debit) ? '' : $this->amount($line->debit),
            'credit' => Money::isZero($line->credit) ? '' : $this->amount($line->credit),
        ])->all();

        $details = [
            'Reference' => $entry->reference,
            'Period' => $entry->period === null ? null : "{$entry->period->name} (FY {$entry->period->fiscal_year})",
            'Source' => $entry->is_system ? $this->sourceLabel($entry) : 'Manual voucher',
            'Posted On' => $entry->posted_at?->format($dateFormat.' h:i A'),
        ];

        if ($entry->reversalOf !== null) {
            $details['Reversal Of'] = $entry->reversalOf->voucher_no.' ('.$entry->reversalOf->entry_date->format($dateFormat).')';
        }

        if ($entry->reversedBy !== null) {
            $details['Reversed By'] = $entry->reversedBy->voucher_no.' ('.$entry->reversedBy->entry_date->format($dateFormat).')';
            $details['Reversal Reason'] = $entry->reversal_reason;
        }

        return $this->pdf->render('pdf.accounting.voucher', [
            'title' => $entry->voucher_type->label().' Voucher',
            'entry' => $entry,
            'voucherDate' => $entry->entry_date->format($dateFormat),
            'statusLabel' => $entry->status->label(),
            'watermark' => match ($entry->status) {
                JournalStatus::Draft => 'DRAFT',
                JournalStatus::Reversed => 'REVERSED',
                JournalStatus::Posted => null,
            },
            'details' => $details,
            'lines' => $lines,
            'totalDebit' => $this->amount($entry->total_debit),
            'totalCredit' => $this->amount($entry->total_credit),
            'amountInWords' => AmountInWords::bdt($total),
            'signatures' => [
                ['label' => 'Prepared By', 'name' => $entry->creator?->name],
                ['label' => 'Checked By', 'name' => null],
                ['label' => 'Approved By', 'name' => $entry->postedBy?->name],
            ],
        ], $entry->voucher_no.'.pdf', $download);
    }

    // ---------------------------------------------------------------------------------
    // Presentation
    // ---------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, subtitle: string, date: string, orientation: string, filters: array<string, string>, columns: list<array<string, mixed>>, blocks: list<array{heading: string|null, rows: list<array{cells: array<string, mixed>, style: string}>}>, summary: list<array{label: string, value: string, emphasis?: bool}>, notes: list<string>}
     */
    public function present(string $statement, array $data): array
    {
        return match ($statement) {
            'trial-balance' => $this->trialBalance($data),
            'general-ledger' => $this->ledger(self::STATEMENTS['general-ledger'], $data, 'Debit', 'Credit'),
            'cash-book' => $this->ledger(self::STATEMENTS['cash-book'], $data, 'Receipts', 'Payments'),
            'bank-book' => $this->ledger(self::STATEMENTS['bank-book'], $data, 'Deposits', 'Withdrawals'),
            'income-statement' => $this->incomeStatement($data),
            'balance-sheet' => $this->balanceSheet($data),
            'cash-flow' => $this->cashFlow($data),
            'receivables' => $this->receivables($data),
            'payables' => $this->payables($data),
            default => throw new InvalidArgumentException("Unknown financial statement [{$statement}]."),
        };
    }

    /** @param  array<string, mixed>  $data */
    private function trialBalance(array $data): array
    {
        $rows = array_map(fn (array $account): array => $this->row([
            'code' => $account['code'],
            'account' => $account['name'],
            'type' => AccountType::from($account['type'])->label(),
            'debit' => $account['debit'],
            'credit' => $account['credit'],
        ]), $data['accounts']);
        $rows[] = $this->row(['account' => 'Total', 'debit' => $data['totals']['debit'], 'credit' => $data['totals']['credit']], 'total');

        return $this->document(self::STATEMENTS['trial-balance'], 'As of '.$this->date($data['as_of']), $data['as_of'], [
            $this->column('code', 'Code'),
            $this->column('account', 'Account'),
            $this->column('type', 'Type'),
            $this->column('debit', 'Debit', 'money', true),
            $this->column('credit', 'Credit', 'money', true),
        ], [['heading' => null, 'rows' => $rows]], notes: $data['is_balanced'] ? [] : [
            'The trial balance is out of balance by '.$this->amount($data['totals']['difference']).'.',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function ledger(string $title, array $data, string $debitLabel, string $creditLabel): array
    {
        $blocks = [];
        foreach ($data['accounts'] as $section) {
            $rows = [$this->row([
                'date' => $data['from'],
                'particulars' => 'Opening balance',
                'balance' => $section['opening_balance'],
                'side' => $section['opening_side'],
            ], 'muted')];

            foreach ($section['lines'] as $line) {
                $rows[] = $this->row([
                    'date' => $line['entry_date'],
                    'voucher_no' => $line['voucher_no'],
                    'particulars' => $line['particulars'],
                    'narration' => trim(($line['description'] ?? '') !== '' ? $line['description'] : (string) $line['narration']),
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'balance' => $line['balance'],
                    'side' => $line['balance_side'],
                ]);
            }

            $rows[] = $this->row([
                'date' => $data['to'],
                'particulars' => 'Closing balance',
                'debit' => $section['total_debit'],
                'credit' => $section['total_credit'],
                'balance' => $section['closing_balance'],
                'side' => $section['closing_side'],
            ], 'total');

            $blocks[] = ['heading' => $section['account']['label'], 'rows' => $rows];
        }

        $summary = [];
        if (isset($data['summary'])) {
            $summary = [
                ['label' => 'Opening balance', 'value' => $data['summary']['opening_balance']],
                ['label' => 'Total '.Str::lower($debitLabel), 'value' => $data['summary']['receipts']],
                ['label' => 'Total '.Str::lower($creditLabel), 'value' => $data['summary']['payments']],
                ['label' => 'Closing balance', 'value' => $data['summary']['closing_balance'], 'emphasis' => true],
            ];
        }

        $filters = [];
        if (! empty($data['account'])) {
            $filters['Account'] = $data['account']['label'];
        }

        return $this->document($title, $this->date($data['from']).' to '.$this->date($data['to']), $data['to'], [
            $this->column('date', 'Date', 'date'),
            $this->column('voucher_no', 'Voucher'),
            $this->column('particulars', 'Particulars'),
            $this->column('narration', 'Narration'),
            $this->column('debit', $debitLabel, 'money', true),
            $this->column('credit', $creditLabel, 'money', true),
            $this->column('balance', 'Balance', 'money'),
            $this->column('side', 'Dr/Cr'),
        ], $blocks, $summary, $filters, landscape: true, emptyMessage: 'No transactions in this period.');
    }

    /** @param  array<string, mixed>  $data */
    private function incomeStatement(array $data): array
    {
        $blocks = [];
        $accountRows = fn (array $accounts): array => array_map(fn (array $account): array => $this->row([
            'code' => $account['code'],
            'account' => $account['name'],
            'amount' => $account['amount'],
        ]), $accounts);

        $blocks[] = ['heading' => 'Income', 'rows' => [
            ...$accountRows($data['income']['accounts']),
            $this->row(['account' => 'Total income', 'amount' => $data['income']['total']], 'subtotal'),
        ]];

        if ($data['deductions']['accounts'] !== []) {
            $blocks[] = ['heading' => 'Less: Fee adjustments & waivers', 'rows' => [
                ...$accountRows($data['deductions']['accounts']),
                $this->row(['account' => 'Total deductions', 'amount' => $data['deductions']['total']], 'subtotal'),
            ]];
        }

        $blocks[] = ['heading' => null, 'rows' => [$this->row(['account' => 'Net revenue', 'amount' => $data['net_revenue']], 'total')]];
        $blocks[] = ['heading' => 'Expenses', 'rows' => [
            ...$accountRows($data['expenses']['accounts']),
            $this->row(['account' => 'Total expenses', 'amount' => $data['expenses']['total']], 'subtotal'),
        ]];
        $blocks[] = ['heading' => null, 'rows' => [
            $this->row(['account' => $data['is_profit'] ? 'Net profit' : 'Net loss', 'amount' => $data['net_profit']], 'total'),
        ]];

        return $this->document(self::STATEMENTS['income-statement'], $this->date($data['from']).' to '.$this->date($data['to']), $data['to'], [
            $this->column('code', 'Code'),
            $this->column('account', 'Account'),
            $this->column('amount', 'Amount', 'money'),
        ], $blocks);
    }

    /** @param  array<string, mixed>  $data */
    private function balanceSheet(array $data): array
    {
        $accountRows = fn (array $accounts): array => array_map(fn (array $account): array => $this->row([
            'code' => $account['code'],
            'account' => $account['name'],
            'amount' => $account['amount'],
        ]), $accounts);

        $twoPart = function (array $section, string $currentLabel, string $nonCurrentLabel, string $totalLabel) use ($accountRows): array {
            return [
                $this->row(['account' => $currentLabel], 'section'),
                ...$accountRows($section['current']['accounts']),
                $this->row(['account' => 'Total '.Str::lower($currentLabel), 'amount' => $section['current']['total']], 'subtotal'),
                $this->row(['account' => $nonCurrentLabel], 'section'),
                ...$accountRows($section['non_current']['accounts']),
                $this->row(['account' => 'Total '.Str::lower($nonCurrentLabel), 'amount' => $section['non_current']['total']], 'subtotal'),
                $this->row(['account' => $totalLabel, 'amount' => $section['total']], 'total'),
            ];
        };

        $equityRows = $accountRows($data['equity']['accounts']);
        if (! Money::isZero($data['equity']['prior_years_earnings'])) {
            $equityRows[] = $this->row(['account' => 'Profit / (loss) of prior fiscal years', 'amount' => $data['equity']['prior_years_earnings']]);
        }
        $equityRows[] = $this->row(['account' => 'Current year earnings', 'amount' => $data['equity']['current_year_earnings']]);
        $equityRows[] = $this->row(['account' => 'Total equity', 'amount' => $data['equity']['total']], 'total');

        $blocks = [
            ['heading' => 'Assets', 'rows' => $twoPart($data['assets'], 'Current assets', 'Non-current assets', 'Total assets')],
            ['heading' => 'Liabilities', 'rows' => $twoPart($data['liabilities'], 'Current liabilities', 'Long-term liabilities', 'Total liabilities')],
            ['heading' => 'Equity', 'rows' => $equityRows],
            ['heading' => null, 'rows' => [$this->row(['account' => 'Total liabilities & equity', 'amount' => $data['total_liabilities_and_equity']], 'total')]],
        ];

        return $this->document(self::STATEMENTS['balance-sheet'], 'As of '.$this->date($data['as_of']), $data['as_of'], [
            $this->column('code', 'Code'),
            $this->column('account', 'Account'),
            $this->column('amount', 'Amount', 'money'),
        ], $blocks, notes: $data['is_balanced'] ? [] : [
            'Assets differ from liabilities and equity by '.$this->amount($data['difference']).'.',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function cashFlow(array $data): array
    {
        $blocks = [];
        foreach (['operating', 'investing', 'financing'] as $key) {
            $category = $data[$key];
            $rows = array_map(fn (array $item): array => $this->row([
                'code' => $item['code'],
                'account' => $item['name'],
                'inflow' => $item['inflow'],
                'outflow' => $item['outflow'],
                'net' => $item['net'],
            ]), $category['items']);
            $rows[] = $this->row([
                'account' => 'Net cash from '.Str::lower($category['label']),
                'inflow' => $category['inflow'],
                'outflow' => $category['outflow'],
                'net' => $category['net'],
            ], 'subtotal');

            $blocks[] = ['heading' => $category['label'], 'rows' => $rows];
        }

        $summary = [
            ['label' => 'Opening cash & cash equivalents', 'value' => $data['opening_balance']],
            ['label' => 'Net change in cash', 'value' => $data['net_change']],
            ['label' => 'Closing cash & cash equivalents', 'value' => $data['closing_balance'], 'emphasis' => true],
        ];

        return $this->document(self::STATEMENTS['cash-flow'], $this->date($data['from']).' to '.$this->date($data['to']), $data['to'], [
            $this->column('code', 'Code'),
            $this->column('account', 'Counter account'),
            $this->column('inflow', 'Inflow', 'money', true),
            $this->column('outflow', 'Outflow', 'money', true),
            $this->column('net', 'Net', 'money'),
        ], $blocks, $summary, notes: $data['is_reconciled'] ? [] : [
            'The computed closing balance differs from the ledger closing balance ('.$this->amount($data['ledger_closing_balance']).').',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function receivables(array $data): array
    {
        $blocks = [];
        foreach ($data['students'] as $group) {
            $student = $group['student'];
            $rows = array_map(fn (array $invoice): array => $this->row([
                'invoice_no' => $invoice['invoice_no'],
                'invoice_date' => $invoice['invoice_date'],
                'due_date' => $invoice['due_date'],
                'course' => $invoice['course']['name'] ?? null,
                'balance_due' => $invoice['balance_due'],
                ...$invoice['buckets'],
            ]), $group['invoices']);
            $rows[] = $this->row(['invoice_no' => 'Student total', 'balance_due' => $group['balance_due'], ...$group['totals']], 'subtotal');

            $blocks[] = [
                'heading' => trim(($student['name'] ?? 'Unknown student').' ('.($student['student_code'] ?? '-').')'.(! empty($student['phone']) ? ' · '.$student['phone'] : '')),
                'rows' => $rows,
            ];
        }

        $totals = $data['totals'];
        $blocks[] = ['heading' => null, 'rows' => [$this->row(['invoice_no' => 'Grand total', ...$totals], 'total')]];

        return $this->document(self::STATEMENTS['receivables'], 'As of '.$this->date($data['as_of']), $data['as_of'], [
            $this->column('invoice_no', 'Invoice'),
            $this->column('invoice_date', 'Invoice Date', 'date'),
            $this->column('due_date', 'Due Date', 'date'),
            $this->column('course', 'Course'),
            $this->column('balance_due', 'Balance', 'money'),
            ...$this->bucketColumns(),
        ], $blocks, $this->reconciliationSummary($data['reconciliation'], 'Total receivable'), landscape: true, emptyMessage: 'No outstanding invoices.');
    }

    /** @param  array<string, mixed>  $data */
    private function payables(array $data): array
    {
        $blocks = [];
        foreach ($data['vendors'] as $group) {
            $rows = array_map(fn (array $expense): array => $this->row([
                'expense_no' => $expense['expense_no'],
                'expense_date' => $expense['expense_date'],
                'title' => $expense['title'],
                'category' => $expense['category'],
                'age_days' => $expense['age_days'],
                'amount' => $expense['amount'],
                ...$expense['buckets'],
            ]), $group['expenses']);
            $rows[] = $this->row(['expense_no' => 'Vendor total', 'amount' => $group['amount'], ...$group['totals']], 'subtotal');

            $blocks[] = ['heading' => $group['vendor'] ?? 'Unspecified vendor', 'rows' => $rows];
        }

        $blocks[] = ['heading' => null, 'rows' => [$this->row(['expense_no' => 'Grand total', ...$data['totals']], 'total')]];

        return $this->document(self::STATEMENTS['payables'], 'As of '.$this->date($data['as_of']), $data['as_of'], [
            $this->column('expense_no', 'Expense'),
            $this->column('expense_date', 'Date', 'date'),
            $this->column('title', 'Description'),
            $this->column('category', 'Category'),
            $this->column('age_days', 'Age (days)', 'number'),
            $this->column('amount', 'Amount', 'money'),
            ...$this->bucketColumns(),
        ], $blocks, $this->reconciliationSummary($data['reconciliation'], 'Total payable'), landscape: true, emptyMessage: 'No unpaid expenses.');
    }

    // ---------------------------------------------------------------------------------
    // Building blocks
    // ---------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array{heading: string|null, rows: list<array{cells: array<string, mixed>, style: string}>}>  $blocks
     * @param  list<array{label: string, value: string, emphasis?: bool}>  $summary
     * @param  array<string, string>  $filters
     * @param  list<string>  $notes
     */
    private function document(string $title, string $subtitle, string $date, array $columns, array $blocks, array $summary = [], array $filters = [], array $notes = [], bool $landscape = false, ?string $emptyMessage = null): array
    {
        if ($emptyMessage !== null && count(array_filter($blocks, fn (array $block): bool => $block['heading'] !== null)) === 0) {
            $notes[] = $emptyMessage;
        }

        return [
            'title' => $title,
            'subtitle' => $subtitle.' · Amounts in '.setting('currency_code', 'BDT'),
            'date' => $date,
            'orientation' => $landscape ? PdfService::LANDSCAPE : PdfService::PORTRAIT,
            'filters' => $filters,
            'columns' => $columns,
            'blocks' => $blocks,
            'summary' => $summary,
            'notes' => $notes,
        ];
    }

    /** @return array{key: string, label: string, format: string, align: string, blank_zero: bool} */
    private function column(string $key, string $label, string $format = 'text', bool $blankZero = false): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'format' => $format,
            'align' => in_array($format, ['money', 'number'], true) ? 'right' : 'left',
            'blank_zero' => $blankZero,
        ];
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array{cells: array<string, mixed>, style: string}
     */
    private function row(array $cells, string $style = 'normal'): array
    {
        return ['cells' => $cells, 'style' => $style];
    }

    /** @return list<array<string, mixed>> */
    private function bucketColumns(): array
    {
        $columns = [];
        foreach (FinancialStatementService::AGING_BUCKETS as $key => $label) {
            $columns[] = $this->column($key, $label, 'money', true);
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $reconciliation
     * @return list<array{label: string, value: string, emphasis?: bool}>
     */
    private function reconciliationSummary(array $reconciliation, string $totalLabel): array
    {
        return [
            ['label' => $totalLabel, 'value' => $reconciliation['report_total'], 'emphasis' => true],
            ['label' => 'Ledger balance ('.$reconciliation['account']['label'].')', 'value' => $reconciliation['ledger_balance']],
            ['label' => 'Difference', 'value' => $reconciliation['difference']],
        ];
    }

    /**
     * Formats every cell of every block for print.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array{heading: string|null, rows: list<array{cells: array<string, mixed>, style: string}>}>  $blocks
     * @return list<array{heading: string|null, rows: list<array{cells: array<string, string>, style: string}>}>
     */
    private function formatBlocks(array $columns, array $blocks): array
    {
        $dateFormat = (string) setting('date_format', 'd M Y');

        return array_map(fn (array $block): array => [
            'heading' => $block['heading'],
            'rows' => array_map(function (array $row) use ($columns, $dateFormat): array {
                $cells = [];
                foreach ($columns as $column) {
                    $value = $row['cells'][$column['key']] ?? null;
                    $cells[$column['key']] = match (true) {
                        $value === null || $value === '' => '',
                        $column['format'] === 'money' => $column['blank_zero'] && $row['style'] === 'normal' && Money::isZero($value) ? '' : $this->amount($value),
                        $column['format'] === 'date' => CarbonImmutable::parse((string) $value)->format($dateFormat),
                        $column['format'] === 'number' => number_format((int) $value),
                        default => (string) $value,
                    };
                }

                return ['cells' => $cells, 'style' => $row['style']];
            }, $block['rows']),
        ], $blocks);
    }

    /**
     * Flattens the blocks into one sheet (a "Section" column carries the block heading).
     *
     * @param  array<string, mixed>  $document
     */
    private function xlsx(array $document): Response
    {
        $hasSections = count(array_filter($document['blocks'], fn (array $block): bool => $block['heading'] !== null)) > 0;
        $columns = array_map(fn (array $column): array => [
            'key' => $column['key'],
            'label' => $column['label'],
            'format' => $column['format'],
        ], $document['columns']);

        if ($hasSections) {
            array_unshift($columns, ['key' => 'section', 'label' => 'Section', 'format' => 'text']);
        }

        $rows = [];
        foreach ($document['blocks'] as $block) {
            foreach ($block['rows'] as $row) {
                $rows[] = ['section' => $block['heading'], ...$row['cells']];
            }
        }

        // The spreadsheet has no summary area: append the summary as labelled rows.
        $labelKey = collect($document['columns'])->firstWhere('format', 'text')['key'] ?? null;
        $valueKey = collect($document['columns'])->where('format', 'money')->last()['key'] ?? null;
        if ($labelKey !== null && $valueKey !== null) {
            foreach ($document['summary'] as $item) {
                $rows[] = ['section' => 'Summary', $labelKey => $item['label'], $valueKey => $item['value']];
            }
        }

        return ExportResponder::download('xlsx', $document['title'], $columns, $rows, [
            'filters' => $document['filters'],
        ]);
    }

    /** "1,250.00"; negatives in parentheses: "(1,250.00)". */
    private function amount(mixed $value): string
    {
        $value = Money::of($value);
        $formatted = Money::format(Money::abs($value), '');

        return Money::isNegative($value) ? '('.$formatted.')' : $formatted;
    }

    private function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format((string) setting('date_format', 'd M Y'));
    }

    private function sourceLabel(JournalEntry $entry): string
    {
        $type = $entry->source_type === null ? 'Document' : Str::headline(class_basename($entry->source_type));

        return trim("{$type} #{$entry->source_id} · {$entry->source_event}");
    }
}
