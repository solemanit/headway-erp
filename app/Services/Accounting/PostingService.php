<?php

namespace App\Services\Accounting;

use App\Enums\AdjustmentType;
use App\Enums\ExpensePaymentStatus;
use App\Enums\VoucherType;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Course;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Automatic ledger postings for business documents (docs/ARCHITECTURE.md §7.7, §8).
 *
 * Revenue is recognised once, at invoicing (accrual); collections only move the
 * receivable into cash. Every method:
 *  - must be called inside the caller's transaction, after the caller has locked
 *    the source row (it opens a savepoint of its own, so it is atomic either way);
 *  - is idempotent per (source_type, source_id, source_event): a repeated call
 *    returns the entry recorded the first time (the unique index on those three
 *    columns is the last line of defence against concurrent duplicates);
 *  - creates a posted, `is_system` entry numbered via DocumentNumberService in
 *    the open accounting period of its date (closed period → BusinessRuleException 422);
 *  - stamps created_by / posted_by with the authenticated user (null in console jobs);
 *  - uses the source document number as the entry reference and in the narration;
 *  - writes the entry id back to the source where a link column exists
 *    (payments.journal_entry_id, invoice_adjustments.journal_entry_id,
 *    expenses.journal_entry_id / payment_journal_entry_id), only while it is
 *    still null (the models' set-once guards), on a fresh copy of the row so the
 *    caller's unsaved changes are never persisted by accident.
 *
 * Dates: invoice → invoice_date, adjustment → its creation date, payment →
 * payment_date, expense approval → expense_date, expense payment → paid_at,
 * reversals → today (never earlier than the original entry date).
 */
class PostingService
{
    public const string INVOICE_ISSUED = 'invoice.issued';

    public const string INVOICE_CANCELLED = 'invoice.cancelled';

    public const string INVOICE_ADJUSTED = 'invoice.adjusted';

    public const string PAYMENT_RECEIVED = 'payment.received';

    public const string PAYMENT_VOIDED = 'payment.voided';

    public const string EXPENSE_APPROVED = 'expense.approved';

    public const string EXPENSE_PAID = 'expense.paid';

    /** Reversal of the expense.approved entry when an expense is cancelled. */
    public const string EXPENSE_CANCELLED = 'expense.cancelled';

    /** Reversal of the expense.paid entry when an expense is cancelled. */
    public const string EXPENSE_PAYMENT_CANCELLED = 'expense.payment_cancelled';

    public function __construct(
        private readonly JournalService $journals,
        private readonly AccountResolver $accounts,
    ) {}

    /**
     * invoice.issued — journal voucher dated invoice_date:
     * Dr 1150 Accounts Receivable (student) / Cr 4100 Course Fee Income
     * (final_fee − transfer_credit) and Cr 2120 VAT / Tax Payable (tax_amount).
     * Returns null when the invoice total is zero (e.g. full scholarship).
     */
    public function postInvoice(Invoice $invoice): ?JournalEntry
    {
        return DB::transaction(function () use ($invoice): ?JournalEntry {
            $existing = $this->journals->findBySource($invoice, self::INVOICE_ISSUED);
            if ($existing !== null) {
                return $existing;
            }

            [$income, $tax] = $this->invoiceRevenue($invoice);
            $receivable = Money::add($income, $tax);
            if (! Money::isPositive($receivable)) {
                return null;
            }

            $student = $this->studentLabel($invoice->student_id);
            $course = $this->courseLabel($invoice->course_id);
            $lines = [$this->debit($this->accounts->byKey('receivable'), $receivable, "Course fee receivable: {$invoice->invoice_no} ({$student})", $invoice->student_id)];
            if (Money::isPositive($income)) {
                $lines[] = $this->credit($this->accounts->byKey('course_income'), $income, "Course fee: {$course}");
            }
            if (Money::isPositive($tax)) {
                $lines[] = $this->credit($this->accounts->byKey('tax_payable'), $tax, (string) setting('tax_label', 'VAT')." on {$invoice->invoice_no}");
            }

            return $this->journals->recordSystemEntry($invoice, self::INVOICE_ISSUED, [
                'voucher_type' => VoucherType::Journal,
                'entry_date' => $invoice->invoice_date,
                'reference' => $invoice->invoice_no,
                'narration' => "Course fee invoice {$invoice->invoice_no}: {$student}, {$course}.",
                'lines' => $lines,
            ]);
        }, 3);
    }

    /**
     * invoice.cancelled — reverses the invoice.issued entry (dated today) and,
     * so that the student's receivable returns exactly to zero, every posted
     * adjustment entry of the invoice (each recorded as invoice.cancelled on
     * its adjustment). Returns the reversal of invoice.issued, or null when the
     * invoice was never posted (zero total).
     */
    public function reverseInvoice(Invoice $invoice, string $reason): ?JournalEntry
    {
        return DB::transaction(function () use ($invoice, $reason): ?JournalEntry {
            $why = "Invoice {$invoice->invoice_no} cancelled: ".trim($reason);

            $adjustmentEntries = JournalEntry::query()
                ->where('source_type', (new InvoiceAdjustment)->getMorphClass())
                ->whereIn('source_id', InvoiceAdjustment::query()->where('invoice_id', $invoice->getKey())->select('id'))
                ->where('source_event', self::INVOICE_ADJUSTED)
                ->orderBy('id')
                ->get();

            foreach ($adjustmentEntries as $entry) {
                $this->journals->reverseSystemEntry($entry, self::INVOICE_CANCELLED, $why);
            }

            $issued = $this->journals->findBySource($invoice, self::INVOICE_ISSUED);

            return $issued === null ? null : $this->journals->reverseSystemEntry($issued, self::INVOICE_CANCELLED, $why);
        }, 3);
    }

    /**
     * invoice.adjusted (source = the adjustment) — adjustment voucher dated the
     * adjustment's creation date:
     *  - decrease (negative amount: waiver, discount, cancellation, transfer, correction−):
     *    Dr 4900 Fee Adjustments & Waivers / Cr 1150 AR;
     *  - increase (positive amount): Dr 1150 AR / Cr 4100 Course Fee Income
     *    (surcharge, correction+) or Cr 4300 Service Income (late_fee).
     * Returns null for a zero amount. Waiver, discount, cancellation and transfer
     * must be negative and surcharge / late fee positive (422 otherwise).
     */
    public function postInvoiceAdjustment(InvoiceAdjustment $adjustment): ?JournalEntry
    {
        return DB::transaction(function () use ($adjustment): ?JournalEntry {
            $existing = $this->journals->findBySource($adjustment, self::INVOICE_ADJUSTED);
            if ($existing !== null) {
                $this->link($adjustment, ['journal_entry_id' => $existing->getKey()]);

                return $existing;
            }

            $amount = Money::of($adjustment->amount);
            if (Money::isZero($amount)) {
                return null;
            }

            $this->assertAdjustmentSign($adjustment->type, $amount);

            $invoice = Invoice::query()->findOrFail($adjustment->invoice_id);
            $value = Money::abs($amount);
            $label = $adjustment->type->label();
            $receivable = $this->accounts->byKey('receivable');

            $lines = Money::isNegative($amount)
                ? [
                    $this->debit($this->accounts->byKey('fee_adjustments'), $value, "{$label}: {$adjustment->reason}"),
                    $this->credit($receivable, $value, "{$label} on {$invoice->invoice_no}", $invoice->student_id),
                ]
                : [
                    $this->debit($receivable, $value, "{$label} on {$invoice->invoice_no}", $invoice->student_id),
                    $this->credit(
                        $this->accounts->byKey($adjustment->type === AdjustmentType::LateFee ? 'service_income' : 'course_income'),
                        $value,
                        "{$label}: {$adjustment->reason}",
                    ),
                ];

            $entry = $this->journals->recordSystemEntry($adjustment, self::INVOICE_ADJUSTED, [
                'voucher_type' => VoucherType::Adjustment,
                'entry_date' => $adjustment->created_at ?? today(),
                'reference' => $invoice->invoice_no,
                'narration' => "Invoice adjustment ({$label}) on {$invoice->invoice_no}: {$adjustment->reason}",
                'lines' => $lines,
            ]);

            $this->link($adjustment, ['journal_entry_id' => $entry->getKey()]);

            return $entry;
        }, 3);
    }

    /**
     * payment.received — receipt voucher dated payment_date:
     * Dr deposit account (payments.deposit_account_id, else the account mapped to
     * the payment method) / Cr 1150 AR (student). Links payments.journal_entry_id.
     *
     * @throws BusinessRuleException 422 for a non-positive amount or an invalid deposit account, 409 for a voided payment
     */
    public function postPayment(Payment $payment): JournalEntry
    {
        return DB::transaction(function () use ($payment): JournalEntry {
            $existing = $this->journals->findBySource($payment, self::PAYMENT_RECEIVED);
            if ($existing !== null) {
                $this->link($payment, ['journal_entry_id' => $existing->getKey()]);

                return $existing;
            }

            $amount = Money::of($payment->amount);
            if (! Money::isPositive($amount)) {
                throw new BusinessRuleException("Payment {$payment->receipt_no} has no amount to post.", 422, [], 'posting_zero_amount');
            }

            if ($payment->isVoided()) {
                throw new BusinessRuleException("Payment {$payment->receipt_no} is voided and cannot be posted.", 409, [], 'posting_voided_payment');
            }

            $deposit = $this->depositAccount($payment);
            $invoiceNo = (string) Invoice::query()->whereKey($payment->invoice_id)->value('invoice_no');
            $student = $this->studentLabel($payment->student_id);
            $method = $payment->payment_method->label().($payment->method_reference ? " ({$payment->method_reference})" : '');

            $entry = $this->journals->recordSystemEntry($payment, self::PAYMENT_RECEIVED, [
                'voucher_type' => VoucherType::Receipt,
                'entry_date' => $payment->payment_date,
                'reference' => $payment->receipt_no,
                'narration' => "Payment received {$payment->receipt_no} ({$payment->transaction_ref}) from {$student} against {$invoiceNo} via {$method}.",
                'lines' => [
                    $this->debit($deposit, $amount, "Collected via {$method}"),
                    $this->credit($this->accounts->byKey('receivable'), $amount, "Payment {$payment->receipt_no} against {$invoiceNo}", $payment->student_id),
                ],
            ]);

            $this->link($payment, ['journal_entry_id' => $entry->getKey()]);

            return $entry;
        }, 3);
    }

    /**
     * payment.voided — reverses the payment.received voucher (receipt voucher
     * dated today, swapped lines).
     *
     * @throws BusinessRuleException 409 when the payment was never posted
     */
    public function reversePayment(Payment $payment, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($payment, $reason): JournalEntry {
            $existing = $this->journals->findBySource($payment, self::PAYMENT_VOIDED);
            if ($existing !== null) {
                return $existing;
            }

            $received = $this->journals->findBySource($payment, self::PAYMENT_RECEIVED);
            if ($received === null) {
                throw new BusinessRuleException(
                    "Payment {$payment->receipt_no} has no posted receipt voucher to reverse.",
                    409,
                    [],
                    'posting_missing',
                );
            }

            return $this->journals->reverseSystemEntry($received, self::PAYMENT_VOIDED, "Payment {$payment->receipt_no} voided: ".trim($reason));
        }, 3);
    }

    /**
     * expense.approved — dated expense_date:
     *  - paid: payment voucher Dr category account / Cr payment account
     *    (expenses.payment_account_id, else the account mapped to the payment
     *    method; stored on the expense when it was empty);
     *  - unpaid: journal voucher Dr category account / Cr 2110 Accounts Payable.
     * Links expenses.journal_entry_id.
     *
     * @throws BusinessRuleException 422 for a non-positive amount, an unmapped category or an invalid payment account
     */
    public function postExpense(Expense $expense): JournalEntry
    {
        return DB::transaction(function () use ($expense): JournalEntry {
            $existing = $this->journals->findBySource($expense, self::EXPENSE_APPROVED);
            if ($existing !== null) {
                $this->link($expense, ['journal_entry_id' => $existing->getKey()]);

                return $existing;
            }

            $amount = $this->expenseAmount($expense);
            $expenseAccount = $this->expenseAccount($expense);
            $vendor = $expense->vendor !== null && trim($expense->vendor) !== '' ? " ({$expense->vendor})" : '';
            $paid = $expense->payment_status === ExpensePaymentStatus::Paid;
            $paymentAccount = $paid ? $this->expensePaymentAccount($expense) : null;

            $entry = $this->journals->recordSystemEntry($expense, self::EXPENSE_APPROVED, [
                'voucher_type' => $paid ? VoucherType::Payment : VoucherType::Journal,
                'entry_date' => $expense->expense_date,
                'reference' => $expense->expense_no,
                'narration' => "Expense {$expense->expense_no}: {$expense->title}{$vendor}".($paid ? '.' : ', payable.'),
                'lines' => [
                    $this->debit($expenseAccount, $amount, $expense->title),
                    $paymentAccount !== null
                        ? $this->credit($paymentAccount, $amount, "Paid: {$expense->expense_no}")
                        : $this->credit($this->accounts->byKey('payable'), $amount, "Payable: {$expense->expense_no}{$vendor}"),
                ],
            ]);

            $link = ['journal_entry_id' => $entry->getKey()];
            if ($paymentAccount !== null) {
                $link['payment_account_id'] = $paymentAccount->getKey();
            }
            $this->link($expense, $link);

            return $entry;
        }, 3);
    }

    /**
     * expense.paid — payment voucher dated paid_at for an expense approved as
     * unpaid: Dr 2110 Accounts Payable / Cr payment account. Links
     * expenses.payment_journal_entry_id (and payment_account_id when empty).
     *
     * @throws BusinessRuleException 409 when the expense was not posted as a payable (not approved, paid at approval, or cancelled); 422 without paid_at or a valid payment account
     */
    public function postExpensePayment(Expense $expense): JournalEntry
    {
        return DB::transaction(function () use ($expense): JournalEntry {
            $existing = $this->journals->findBySource($expense, self::EXPENSE_PAID);
            if ($existing !== null) {
                $this->link($expense, ['payment_journal_entry_id' => $existing->getKey()]);

                return $existing;
            }

            $approval = $this->journals->findBySource($expense, self::EXPENSE_APPROVED);
            if ($approval === null) {
                throw new BusinessRuleException(
                    "Expense {$expense->expense_no} has not been posted to the ledger yet. Approve it before recording its payment.",
                    409,
                    [],
                    'posting_missing',
                );
            }

            if ($approval->isReversed()) {
                throw new BusinessRuleException("Expense {$expense->expense_no} has been cancelled.", 409, [], 'posting_reversed');
            }

            $payable = $this->accounts->byKey('payable');
            $payableAmount = Money::sum(JournalLine::query()
                ->where('journal_entry_id', $approval->getKey())
                ->where('account_id', $payable->getKey())
                ->pluck('credit'));

            if (! Money::isPositive($payableAmount)) {
                throw new BusinessRuleException(
                    "Expense {$expense->expense_no} was already paid when it was approved; there is no payable to settle.",
                    409,
                    [],
                    'expense_not_payable',
                );
            }

            $amount = $this->expenseAmount($expense);
            if (! Money::eq($amount, $payableAmount)) {
                throw new BusinessRuleException(
                    "Expense {$expense->expense_no} amount ({$amount}) differs from its posted payable ({$payableAmount}).",
                    409,
                    [],
                    'expense_payable_mismatch',
                );
            }

            if ($expense->paid_at === null) {
                throw new BusinessRuleException(
                    "Expense {$expense->expense_no} has no payment date.",
                    422,
                    ['paid_at' => ['The payment date is required.']],
                );
            }

            $paymentAccount = $this->expensePaymentAccount($expense);
            $vendor = $expense->vendor !== null && trim($expense->vendor) !== '' ? " ({$expense->vendor})" : '';

            $entry = $this->journals->recordSystemEntry($expense, self::EXPENSE_PAID, [
                'voucher_type' => VoucherType::Payment,
                'entry_date' => $expense->paid_at,
                'reference' => $expense->expense_no,
                'narration' => "Payment of expense {$expense->expense_no}: {$expense->title}{$vendor}.",
                'lines' => [
                    $this->debit($payable, $amount, "Settlement of {$expense->expense_no}{$vendor}"),
                    $this->credit($paymentAccount, $amount, "Paid: {$expense->expense_no}"),
                ],
            ]);

            $this->link($expense, [
                'payment_journal_entry_id' => $entry->getKey(),
                'payment_account_id' => $paymentAccount->getKey(),
            ]);

            return $entry;
        }, 3);
    }

    /**
     * expense.cancelled — reverses every posted entry of the expense (dated
     * today): the expense.paid settlement first (recorded as
     * expense.payment_cancelled), then the expense.approved entry (recorded as
     * expense.cancelled). Idempotent.
     *
     * @return list<JournalEntry> the reversal entries, in that order (empty when nothing was posted)
     */
    public function reverseExpense(Expense $expense, string $reason): array
    {
        return DB::transaction(function () use ($expense, $reason): array {
            $why = "Expense {$expense->expense_no} cancelled: ".trim($reason);
            $reversals = [];

            foreach ([self::EXPENSE_PAID => self::EXPENSE_PAYMENT_CANCELLED, self::EXPENSE_APPROVED => self::EXPENSE_CANCELLED] as $event => $reversalEvent) {
                $original = $this->journals->findBySource($expense, $event);
                if ($original !== null) {
                    $reversals[] = $this->journals->reverseSystemEntry($original, $reversalEvent, $why);
                }
            }

            return $reversals;
        }, 3);
    }

    // ---------------------------------------------------------------------------------

    /**
     * Course income and tax posted at invoicing. When the transfer credit exceeds
     * the final fee, the excess reduces the tax line (total = final + tax − credit ≥ 0).
     *
     * @return array{0: string, 1: string} [income, tax]
     */
    private function invoiceRevenue(Invoice $invoice): array
    {
        $income = Money::sub($invoice->final_fee, $invoice->transfer_credit);
        $tax = Money::of($invoice->tax_amount);

        if (Money::isNegative($income)) {
            $tax = Money::add($tax, $income);
            $income = Money::zero();
        }

        if (Money::isNegative($tax)) {
            throw new BusinessRuleException(
                "Invoice {$invoice->invoice_no}: the transfer credit exceeds the invoice total.",
                422,
                [],
                'posting_negative_invoice',
            );
        }

        return [$income, $tax];
    }

    private function assertAdjustmentSign(AdjustmentType $type, string $amount): void
    {
        $mustDecrease = in_array($type, [AdjustmentType::Waiver, AdjustmentType::Discount, AdjustmentType::Cancellation, AdjustmentType::Transfer], true);
        $mustIncrease = in_array($type, [AdjustmentType::Surcharge, AdjustmentType::LateFee], true);

        if (($mustDecrease && ! Money::isNegative($amount)) || ($mustIncrease && ! Money::isPositive($amount))) {
            $direction = $mustDecrease ? 'reduce' : 'increase';

            throw new BusinessRuleException(
                "A {$type->label()} adjustment must {$direction} the invoice.",
                422,
                ['amount' => ["A {$type->label()} adjustment must {$direction} the invoice."]],
                'posting_adjustment_sign',
            );
        }
    }

    private function depositAccount(Payment $payment): Account
    {
        if ($payment->deposit_account_id === null) {
            return $this->accounts->forPaymentMethod($payment->payment_method);
        }

        $account = Account::query()->find($payment->deposit_account_id);
        if ($account === null) {
            throw new BusinessRuleException("The deposit account of payment {$payment->receipt_no} does not exist.", 422, [], 'payment_account_invalid');
        }

        return $this->accounts->assertCashAccount($account, "payment {$payment->receipt_no}", 'deposit_account_id');
    }

    private function expenseAmount(Expense $expense): string
    {
        $amount = Money::of($expense->amount);
        if (! Money::isPositive($amount)) {
            throw new BusinessRuleException("Expense {$expense->expense_no} has no amount to post.", 422, [], 'posting_zero_amount');
        }

        return $amount;
    }

    /** The (active, non-group) account mapped to the expense category. */
    private function expenseAccount(Expense $expense): Account
    {
        $category = ExpenseCategory::withTrashed()->find($expense->expense_category_id);
        $account = $category?->account_id !== null ? Account::query()->find($category->account_id) : null;

        if ($category === null || $account === null) {
            $name = $category?->name ?? 'of this expense';

            throw new BusinessRuleException(
                "The expense category {$name} is not mapped to a ledger account.",
                422,
                ['expense_category_id' => ['The expense category is not mapped to a ledger account.']],
                'expense_category_unmapped',
            );
        }

        if (! $account->isPostable()) {
            $problem = $account->is_group ? 'is a group account' : 'is inactive';

            throw new BusinessRuleException(
                "The ledger account {$account->code} · {$account->name} of expense category {$category->name} {$problem}.",
                422,
                ['expense_category_id' => ["The category's ledger account {$problem}."]],
                'expense_category_unmapped',
            );
        }

        return $account;
    }

    /** The cash-like account an expense is paid from. */
    private function expensePaymentAccount(Expense $expense): Account
    {
        if ($expense->payment_account_id !== null) {
            $account = Account::query()->find($expense->payment_account_id);
            if ($account === null) {
                throw new BusinessRuleException("The payment account of expense {$expense->expense_no} does not exist.", 422, [], 'payment_account_invalid');
            }

            return $this->accounts->assertCashAccount($account, "expense {$expense->expense_no}", 'payment_account_id');
        }

        if ($expense->payment_method === null) {
            throw new BusinessRuleException(
                "Expense {$expense->expense_no} has no payment method or payment account.",
                422,
                ['payment_method' => ['The payment method is required.']],
                'payment_account_invalid',
            );
        }

        return $this->accounts->forPaymentMethod($expense->payment_method);
    }

    /**
     * Writes link columns back to the source row while they are still null
     * (set-once guards), on a fresh copy so the caller's other unsaved changes
     * are not persisted, then syncs the caller's instance.
     *
     * @param  array<string, int>  $values
     */
    private function link(Model $source, array $values): void
    {
        $fresh = $source->newQueryWithoutScopes()->whereKey($source->getKey())->first();
        if ($fresh === null) {
            return;
        }

        $changes = array_filter($values, fn (string $column): bool => $fresh->getAttribute($column) === null, ARRAY_FILTER_USE_KEY);
        if ($changes !== []) {
            $fresh->forceFill($changes)->save();
        }

        foreach (array_keys($values) as $column) {
            $source->setAttribute($column, $fresh->getAttribute($column));
            $source->syncOriginalAttribute($column);
        }
    }

    /** @return array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null} */
    private function debit(Account $account, string $amount, ?string $description = null, ?int $studentId = null): array
    {
        return ['account_id' => $account->getKey(), 'debit' => Money::of($amount), 'credit' => Money::zero(), 'description' => $description, 'student_id' => $studentId];
    }

    /** @return array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null} */
    private function credit(Account $account, string $amount, ?string $description = null, ?int $studentId = null): array
    {
        return ['account_id' => $account->getKey(), 'debit' => Money::zero(), 'credit' => Money::of($amount), 'description' => $description, 'student_id' => $studentId];
    }

    private function studentLabel(?int $studentId): string
    {
        $student = $studentId === null ? null : Student::withTrashed()->find($studentId, ['id', 'student_code', 'name']);

        return $student === null ? 'unknown student' : "{$student->name} ({$student->student_code})";
    }

    private function courseLabel(?int $courseId): string
    {
        $course = $courseId === null ? null : Course::withTrashed()->find($courseId, ['id', 'code', 'name']);

        return $course === null ? 'course' : "{$course->code} {$course->name}";
    }
}
