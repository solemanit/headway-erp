<?php

namespace Tests\Unit\Models;

use App\Enums\AccountType;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\JournalStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainIntegrityGuardsTest extends TestCase
{
    use RefreshDatabase;

    // ----- Journal entries & lines -------------------------------------------------

    public function test_only_draft_journal_entries_can_be_deleted(): void
    {
        $draft = JournalEntry::factory()->create();
        JournalLine::factory()->for($draft)->count(2)->create();
        $draft->delete();
        $this->assertModelMissing($draft);
        $this->assertSame(0, JournalLine::query()->where('journal_entry_id', $draft->getKey())->count(), 'Draft lines cascade.');

        $posted = JournalEntry::factory()->posted()->create();
        $this->assertConflict(fn () => $posted->delete());
        $this->assertModelExists($posted);

        $reversed = $this->reversedEntry();
        $this->assertConflict(fn () => $reversed->delete());
    }

    public function test_draft_journal_entries_are_freely_editable(): void
    {
        $draft = JournalEntry::factory()->create();
        $draft->update(['narration' => 'Corrected narration.', 'reference' => 'REF-1']);

        $this->assertSame('Corrected narration.', $draft->fresh()->narration);
    }

    public function test_posted_journal_entries_are_immutable_except_for_reversal_fields(): void
    {
        $entry = JournalEntry::factory()->posted('1000')->create();

        $this->assertConflict(fn () => $entry->fresh()->update(['narration' => 'Tampered']));
        $this->assertConflict(fn () => $entry->fresh()->update(['total_debit' => '2000.00']));
        $this->assertConflict(fn () => $entry->fresh()->update(['entry_date' => '2020-01-01']));
        $this->assertConflict(fn () => $entry->fresh()->update(['status' => JournalStatus::Draft]));

        $reversal = JournalEntry::factory()->posted('1000')->create(['reversal_of_id' => $entry->getKey()]);
        $entry->update([
            'status' => JournalStatus::Reversed,
            'reversed_by_entry_id' => $reversal->getKey(),
            'reversed_at' => now(),
            'reversal_reason' => 'Posted to the wrong account.',
            'updated_by' => User::factory()->create()->getKey(),
        ]);

        $entry->refresh();
        $this->assertSame(JournalStatus::Reversed, $entry->status);
        $this->assertSame('1000.00', $entry->total_debit);

        $this->assertConflict(fn () => $entry->fresh()->update(['status' => JournalStatus::Posted]));
        $this->assertConflict(fn () => $entry->fresh()->update(['reversed_by_entry_id' => JournalEntry::factory()->create()->getKey()]));
        $this->assertConflict(fn () => $entry->fresh()->update(['narration' => 'Tampered after reversal']));
    }

    public function test_journal_lines_can_only_change_while_the_entry_is_a_draft(): void
    {
        $draft = JournalEntry::factory()->create();
        $line = JournalLine::factory()->for($draft)->create();
        $line->update(['description' => 'Draft lines are editable.']);
        $this->assertSame('Draft lines are editable.', $line->fresh()->description);

        $posted = JournalEntry::factory()->posted('500')->create();
        $postedLine = $posted->lines()->firstOrFail();

        $this->assertConflict(fn () => JournalLine::factory()->for($posted)->create());
        $this->assertConflict(fn () => $postedLine->update(['debit' => '9999.00']));
        $this->assertConflict(fn () => $postedLine->delete());
        $this->assertConflict(fn () => $line->fresh()->update(['journal_entry_id' => $posted->getKey()]));
        $this->assertSame(2, $posted->lines()->count());
    }

    // ----- Payments & allocations --------------------------------------------------

    public function test_payment_amounts_and_details_cannot_change_after_recording(): void
    {
        $payment = Payment::factory()->method(PaymentMethod::Cash)->create(['amount' => '1500.00']);

        foreach ([
            ['amount' => '1400.00'], ['payment_date' => '2020-01-01'], ['payment_method' => PaymentMethod::Card],
            ['invoice_id' => Invoice::factory()->create()->getKey()], ['receipt_no' => 'RCT-2026-000001'],
            ['deposit_account_id' => Account::factory()->cash()->create()->getKey()], ['received_by' => null],
        ] as $change) {
            $this->assertConflict(fn () => $payment->fresh()->update($change), 'Changing '.array_key_first($change));
        }

        $payment->fresh()->update(['notes' => 'Paid by elder brother.']);
        $this->assertSame('Paid by elder brother.', $payment->fresh()->notes);
    }

    public function test_payment_can_only_be_voided_once_and_linked_to_one_journal_entry(): void
    {
        $payment = Payment::factory()->create();
        $entry = JournalEntry::factory()->posted()->create();

        $payment->update(['journal_entry_id' => $entry->getKey()]);
        $this->assertConflict(fn () => $payment->fresh()->update(['journal_entry_id' => JournalEntry::factory()->create()->getKey()]));
        $this->assertConflict(fn () => $payment->fresh()->update(['journal_entry_id' => null]));

        $payment->fresh()->update([
            'status' => PaymentStatus::Voided,
            'voided_by' => User::factory()->create()->getKey(),
            'voided_at' => now(),
            'void_reason' => 'Duplicate entry.',
        ]);
        $this->assertSame(PaymentStatus::Voided, $payment->fresh()->status);

        $this->assertConflict(fn () => $payment->fresh()->update(['status' => PaymentStatus::Completed]));
    }

    public function test_payment_allocations_are_immutable(): void
    {
        $allocation = PaymentAllocation::factory()->create();

        $this->assertConflict(fn () => $allocation->update(['amount' => '1.00']));

        $this->travel(5)->minutes();
        $this->assertConflict(fn () => $allocation->fresh()->touch());
    }

    // ----- Invoices & adjustments --------------------------------------------------

    public function test_cancelled_invoices_cannot_be_updated(): void
    {
        $invoice = Invoice::factory()->create();
        $invoice->update(['notes' => 'Open invoices can be updated.']);

        $invoice->update(['status' => InvoiceStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => 'Admission withdrawn.']);
        $this->assertConflict(fn () => $invoice->fresh()->update(['notes' => 'Too late.']));
        $this->assertConflict(fn () => $invoice->fresh()->update(['status' => InvoiceStatus::Unpaid]));
    }

    public function test_invoice_adjustments_are_immutable_except_for_linking_the_journal_entry_once(): void
    {
        $adjustment = InvoiceAdjustment::factory()->create();

        $this->assertConflict(fn () => $adjustment->fresh()->update(['amount' => '-1.00']));
        $this->assertConflict(fn () => $adjustment->fresh()->update(['reason' => 'Rewritten']));

        $entry = JournalEntry::factory()->posted()->create();
        $adjustment->fresh()->update(['journal_entry_id' => $entry->getKey()]);
        $this->assertSame($entry->getKey(), $adjustment->fresh()->journal_entry_id);

        $this->assertConflict(fn () => $adjustment->fresh()->update(['journal_entry_id' => JournalEntry::factory()->create()->getKey()]));
    }

    public function test_financial_records_cannot_be_deleted(): void
    {
        $allocation = PaymentAllocation::factory()->create();
        $records = [
            Invoice::factory()->create(),
            InvoiceAdjustment::factory()->create(),
            Installment::factory()->create(),
            $allocation->payment,
            $allocation,
        ];

        foreach ($records as $record) {
            $this->assertConflict(fn () => $record->delete(), $record::class);
            $this->assertModelExists($record);
        }
    }

    // ----- Expenses -----------------------------------------------------------------

    public function test_pending_and_rejected_expenses_are_editable_and_deletable(): void
    {
        $pending = Expense::factory()->create();
        $pending->update(['title' => 'Revised title', 'amount' => '2500.00']);
        $this->assertSame('2500.00', $pending->fresh()->amount);

        $rejected = Expense::factory()->rejected()->create();
        $rejected->update(['status' => ExpenseStatus::Pending, 'rejection_reason' => null]);

        $pending->delete();
        $rejected->delete();
        $this->assertSoftDeleted($pending);
        $this->assertSoftDeleted($rejected);
    }

    public function test_approved_expenses_only_allow_cancellation_payment_and_journal_links(): void
    {
        $expense = Expense::factory()->approved()->unpaid()->create();

        $this->assertConflict(fn () => $expense->fresh()->update(['amount' => '1.00']));
        $this->assertConflict(fn () => $expense->fresh()->update(['title' => 'Changed']));
        $this->assertConflict(fn () => $expense->fresh()->update(['status' => ExpenseStatus::Pending]));
        $this->assertConflict(fn () => $expense->fresh()->delete());

        $approvalEntry = JournalEntry::factory()->posted()->create();
        $paymentEntry = JournalEntry::factory()->posted()->create();
        $cash = Account::factory()->cash()->create();
        $expense->fresh()->update(['journal_entry_id' => $approvalEntry->getKey()]);
        $expense->fresh()->update([
            'payment_status' => ExpensePaymentStatus::Paid,
            'payment_method' => PaymentMethod::Cash,
            'paid_at' => today()->toDateString(),
            'payment_account_id' => $cash->getKey(),
            'payment_journal_entry_id' => $paymentEntry->getKey(),
            'updated_by' => User::factory()->create()->getKey(),
        ]);

        $expense->refresh();
        $this->assertSame(ExpensePaymentStatus::Paid, $expense->payment_status);
        $this->assertSame(PaymentMethod::Cash, $expense->payment_method);

        $this->assertConflict(fn () => $expense->fresh()->update(['payment_status' => ExpensePaymentStatus::Unpaid]));
        $this->assertConflict(fn () => $expense->fresh()->update(['payment_method' => PaymentMethod::Bkash]), 'Method is fixed once paid.');
        $this->assertConflict(fn () => $expense->fresh()->update(['journal_entry_id' => $paymentEntry->getKey()]));
        $this->assertConflict(fn () => $expense->fresh()->update(['payment_journal_entry_id' => $approvalEntry->getKey()]));

        $expense->fresh()->update(['status' => ExpenseStatus::Cancelled]);
        $this->assertSame(ExpenseStatus::Cancelled, $expense->fresh()->status);
    }

    public function test_cancelled_expenses_are_final(): void
    {
        $expense = Expense::factory()->cancelled()->unpaid()->create();

        $this->assertConflict(fn () => $expense->fresh()->update(['status' => ExpenseStatus::Approved]));
        $this->assertConflict(fn () => $expense->fresh()->update(['payment_status' => ExpensePaymentStatus::Paid, 'paid_at' => today()->toDateString()]));
        $this->assertConflict(fn () => $expense->fresh()->update(['payment_account_id' => Account::factory()->cash()->create()->getKey()]));
        $this->assertConflict(fn () => $expense->fresh()->delete());
        $this->assertConflict(fn () => $expense->fresh()->forceDelete());

        $expense->fresh()->update(['updated_by' => User::factory()->create()->getKey()]);
        $this->assertModelExists($expense);
    }

    // ----- Accounts -----------------------------------------------------------------

    public function test_system_accounts_cannot_be_deleted_or_change_code_type_or_system_flag(): void
    {
        $system = Account::factory()->cash()->system()->create();

        $this->assertConflict(fn () => $system->fresh()->delete());
        $this->assertConflict(fn () => $system->fresh()->update(['code' => '99999']));
        $this->assertConflict(fn () => $system->fresh()->update(['type' => AccountType::Expense]));
        $this->assertConflict(fn () => $system->fresh()->update(['is_system' => false]));

        $system->fresh()->update(['name' => 'Cash in Hand - Head Office', 'is_active' => false]);
        $this->assertSame('Cash in Hand - Head Office', $system->fresh()->name);

        $custom = Account::factory()->create();
        $custom->update(['code' => '18888']);
        $custom->delete();
        $this->assertModelMissing($custom);
    }

    private function reversedEntry(): JournalEntry
    {
        $entry = JournalEntry::factory()->posted()->create();
        $reversal = JournalEntry::factory()->posted()->create(['reversal_of_id' => $entry->getKey()]);
        $entry->update(['status' => JournalStatus::Reversed, 'reversed_by_entry_id' => $reversal->getKey(), 'reversed_at' => now()]);

        return $entry->fresh();
    }

    private function assertConflict(Closure $action, string $message = ''): void
    {
        try {
            $action();
        } catch (BusinessRuleException $exception) {
            $this->assertSame(409, $exception->status(), $message);

            return;
        }

        $this->fail('Expected a 409 BusinessRuleException. '.$message);
    }
}
