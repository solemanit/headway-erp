<?php

namespace Tests\Unit\Models;

use App\Enums\AccountType;
use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\DiscountStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\InstallmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\JournalStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPlan;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentReminder;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainFactoriesTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{Closure(): Factory<Model>}> */
    public static function factories(): iterable
    {
        yield 'Department' => [fn () => Department::factory()];
        yield 'Department inactive' => [fn () => Department::factory()->inactive()];
        yield 'Designation' => [fn () => Designation::factory()];
        yield 'Designation inactive' => [fn () => Designation::factory()->inactive()];
        yield 'Employee' => [fn () => Employee::factory()];
        yield 'Employee instructor' => [fn () => Employee::factory()->instructor()];
        yield 'Employee withUser' => [fn () => Employee::factory()->withUser()];
        yield 'Employee resigned' => [fn () => Employee::factory()->resigned()];
        yield 'Employee onLeave' => [fn () => Employee::factory()->onLeave()];
        yield 'CourseCategory' => [fn () => CourseCategory::factory()];
        yield 'CourseCategory inactive' => [fn () => CourseCategory::factory()->inactive()];
        yield 'Course' => [fn () => Course::factory()];
        yield 'Course active' => [fn () => Course::factory()->active()];
        yield 'Course draft' => [fn () => Course::factory()->draft()];
        yield 'Course inactive' => [fn () => Course::factory()->inactive()];
        yield 'Course archived' => [fn () => Course::factory()->archived()];
        yield 'Course notDiscountEligible' => [fn () => Course::factory()->notDiscountEligible()];
        yield 'Course withStaff' => [fn () => Course::factory()->withStaff()];
        yield 'Course scheduled' => [fn () => Course::factory()->scheduled()];
        yield 'CourseModule' => [fn () => CourseModule::factory()];
        yield 'CourseDocument' => [fn () => CourseDocument::factory()];
        yield 'Promotion' => [fn () => Promotion::factory()];
        yield 'Promotion percentage' => [fn () => Promotion::factory()->percentage('15')];
        yield 'Promotion fixed' => [fn () => Promotion::factory()->fixed('1500')];
        yield 'Promotion forCourse' => [fn () => Promotion::factory()->forCourse()];
        yield 'Promotion expired' => [fn () => Promotion::factory()->expired()];
        yield 'Promotion upcoming' => [fn () => Promotion::factory()->upcoming()];
        yield 'Promotion exhausted' => [fn () => Promotion::factory()->exhausted()];
        yield 'Promotion inactive' => [fn () => Promotion::factory()->inactive()];
        yield 'Batch' => [fn () => Batch::factory()];
        yield 'Batch upcoming' => [fn () => Batch::factory()->upcoming()];
        yield 'Batch running' => [fn () => Batch::factory()->running()];
        yield 'Batch completed' => [fn () => Batch::factory()->completed()];
        yield 'Batch cancelled' => [fn () => Batch::factory()->cancelled()];
        yield 'Batch full' => [fn () => Batch::factory()->full()];
        yield 'Student' => [fn () => Student::factory()];
        yield 'Student male' => [fn () => Student::factory()->male()];
        yield 'Student female' => [fn () => Student::factory()->female()];
        yield 'Student withEmail' => [fn () => Student::factory()->withEmail()];
        yield 'Student inactive' => [fn () => Student::factory()->inactive()];
        yield 'Student suspended' => [fn () => Student::factory()->suspended()];
        yield 'Student graduated' => [fn () => Student::factory()->graduated()];
        yield 'Account' => [fn () => Account::factory()];
        yield 'Account group' => [fn () => Account::factory()->group()];
        yield 'Account cash' => [fn () => Account::factory()->cash()];
        yield 'Account bank' => [fn () => Account::factory()->bank()];
        yield 'Account mobileWallet' => [fn () => Account::factory()->mobileWallet()];
        yield 'Account receivable' => [fn () => Account::factory()->receivable()];
        yield 'Account payable' => [fn () => Account::factory()->payable()];
        yield 'Account asset' => [fn () => Account::factory()->asset()];
        yield 'Account liability' => [fn () => Account::factory()->liability()];
        yield 'Account equity' => [fn () => Account::factory()->equity()];
        yield 'Account income' => [fn () => Account::factory()->income()];
        yield 'Account expense' => [fn () => Account::factory()->expense()];
        yield 'Account system' => [fn () => Account::factory()->system()];
        yield 'Account inactive' => [fn () => Account::factory()->inactive()];
        yield 'AccountingPeriod' => [fn () => AccountingPeriod::factory()];
        yield 'AccountingPeriod closed' => [fn () => AccountingPeriod::factory()->closed()];
        yield 'JournalEntry' => [fn () => JournalEntry::factory()];
        yield 'JournalEntry posted' => [fn () => JournalEntry::factory()->posted()];
        yield 'JournalEntry system' => [fn () => JournalEntry::factory()->system()];
        yield 'JournalEntry receipt posted' => [fn () => JournalEntry::factory()->voucherType(VoucherType::Receipt)->posted()];
        yield 'JournalLine' => [fn () => JournalLine::factory()];
        yield 'JournalLine credit' => [fn () => JournalLine::factory()->credit('2500')];
        yield 'Enrollment' => [fn () => Enrollment::factory()];
        yield 'Enrollment discounted' => [fn () => Enrollment::factory()->discounted()];
        yield 'Enrollment pendingApproval' => [fn () => Enrollment::factory()->pendingApproval()];
        yield 'Enrollment withApprovedDiscount' => [fn () => Enrollment::factory()->withApprovedDiscount()];
        yield 'Enrollment scholarship' => [fn () => Enrollment::factory()->scholarship()];
        yield 'Enrollment rejected' => [fn () => Enrollment::factory()->rejected()];
        yield 'Enrollment installmentPlan' => [fn () => Enrollment::factory()->installmentPlan(4)];
        yield 'Enrollment cancelled' => [fn () => Enrollment::factory()->cancelled()];
        yield 'Enrollment completed' => [fn () => Enrollment::factory()->completed()];
        yield 'Invoice' => [fn () => Invoice::factory()];
        yield 'Invoice withTax' => [fn () => Invoice::factory()->withTax('7.5')];
        yield 'Invoice withInstallments' => [fn () => Invoice::factory()->withInstallments(3)];
        yield 'Invoice partiallyPaid' => [fn () => Invoice::factory()->partiallyPaid()];
        yield 'Invoice paid' => [fn () => Invoice::factory()->paid()];
        yield 'Invoice cancelled' => [fn () => Invoice::factory()->cancelled()];
        yield 'Invoice installments partiallyPaid' => [fn () => Invoice::factory()->withInstallments(4)->partiallyPaid()];
        yield 'InvoiceAdjustment' => [fn () => InvoiceAdjustment::factory()];
        yield 'InvoiceAdjustment surcharge' => [fn () => InvoiceAdjustment::factory()->surcharge()];
        yield 'InvoiceAdjustment lateFee' => [fn () => InvoiceAdjustment::factory()->lateFee()];
        yield 'InvoiceAdjustment discount' => [fn () => InvoiceAdjustment::factory()->discount()];
        yield 'Installment' => [fn () => Installment::factory()];
        yield 'Installment overdue' => [fn () => Installment::factory()->overdue()];
        yield 'Installment upcoming' => [fn () => Installment::factory()->upcoming()];
        yield 'Installment cancelled' => [fn () => Installment::factory()->cancelled()];
        yield 'Payment' => [fn () => Payment::factory()];
        yield 'Payment voided' => [fn () => Payment::factory()->voided()];
        yield 'Payment bKash' => [fn () => Payment::factory()->method(PaymentMethod::Bkash)];
        yield 'PaymentAllocation' => [fn () => PaymentAllocation::factory()];
        yield 'PaymentReminder' => [fn () => PaymentReminder::factory()];
        yield 'PaymentReminder overdue' => [fn () => PaymentReminder::factory()->overdue()];
        yield 'PaymentReminder manual' => [fn () => PaymentReminder::factory()->manual()];
        yield 'PaymentReminder inApp' => [fn () => PaymentReminder::factory()->inApp()];
        yield 'PaymentReminder failed' => [fn () => PaymentReminder::factory()->failed()];
        yield 'PaymentReminder skipped' => [fn () => PaymentReminder::factory()->skipped()];
        yield 'ExpenseCategory' => [fn () => ExpenseCategory::factory()];
        yield 'ExpenseCategory inactive' => [fn () => ExpenseCategory::factory()->inactive()];
        yield 'ExpenseCategory withoutAccount' => [fn () => ExpenseCategory::factory()->withoutAccount()];
        yield 'Expense' => [fn () => Expense::factory()];
        yield 'Expense approved' => [fn () => Expense::factory()->approved()];
        yield 'Expense rejected' => [fn () => Expense::factory()->rejected()];
        yield 'Expense unpaid' => [fn () => Expense::factory()->unpaid()];
        yield 'Expense approved unpaid' => [fn () => Expense::factory()->approved()->unpaid()];
        yield 'Expense cancelled' => [fn () => Expense::factory()->cancelled()];
        yield 'Expense forEmployee' => [fn () => Expense::factory()->forEmployee()];
        yield 'Expense withDocument' => [fn () => Expense::factory()->withDocument()];
        yield 'StudentAttendance' => [fn () => StudentAttendance::factory()];
        yield 'StudentAttendance present' => [fn () => StudentAttendance::factory()->present()];
        yield 'StudentAttendance absent' => [fn () => StudentAttendance::factory()->absent()];
        yield 'StudentAttendance late' => [fn () => StudentAttendance::factory()->late()];
        yield 'EmployeeAttendance' => [fn () => EmployeeAttendance::factory()];
        yield 'EmployeeAttendance present' => [fn () => EmployeeAttendance::factory()->present()];
        yield 'EmployeeAttendance absent' => [fn () => EmployeeAttendance::factory()->absent()];
    }

    /** @param  Closure(): Factory<Model>  $factory */
    #[DataProvider('factories')]
    public function test_factory_and_state_create_valid_rows(Closure $factory): void
    {
        $models = $factory()->count(3)->create();

        $this->assertCount(3, $models);
        $this->assertCount(3, $models->pluck('id')->unique());

        foreach ($models as $model) {
            $this->assertModelExists($model);
            // Re-reading every attribute through its cast proves the stored values are valid (enums, dates, json, encryption).
            $this->assertIsArray($model->fresh()->attributesToArray());
        }
    }

    public function test_people_have_bangladeshi_phone_numbers_and_safe_emails(): void
    {
        $students = Student::factory()->withEmail()->count(5)->create();
        $employees = Employee::factory()->count(5)->create();

        foreach ([...$students, ...$employees] as $person) {
            $this->assertMatchesRegularExpression('/^01[3-9]\d{8}$/', $person->phone);
            $this->assertMatchesRegularExpression('/@example\.(com|net|org)$/', $person->email);
        }
        $this->assertMatchesRegularExpression('/^HIT-\d{4}-\d{5}$/', $students->first()->student_code);
        $this->assertMatchesRegularExpression('/^EMP-\d{4}$/', $employees->first()->employee_code);
    }

    public function test_course_titles_follow_their_category_and_fees_are_realistic(): void
    {
        $category = CourseCategory::factory()->create(['name' => 'Networking Bootcamp']);
        $course = Course::factory()->for($category, 'category')->create();

        $this->assertContains($course->name, ['CCNA Routing & Switching', 'MikroTik Network Administration (MTCNA)', 'Linux Server Administration']);
        $this->assertStringStartsWith('NET-', $course->code);
        $this->assertTrue(Money::gte($course->regular_fee, '4000') && Money::lte($course->regular_fee, '35000'));
        $this->assertSame(CourseStatus::Active, $course->status);
    }

    public function test_enrollment_fee_snapshot_and_discount_math(): void
    {
        $course = Course::factory()->create(['regular_fee' => '20000.00']);

        $plain = Enrollment::factory()->for($course)->create();
        $this->assertSame('20000.00', $plain->regular_fee);
        $this->assertSame('0.00', $plain->discount_amount);
        $this->assertSame('20000.00', $plain->final_fee);

        $discounted = Enrollment::factory()->for($course)->discounted()->create();
        $this->assertSame('2000.00', $discounted->discount_amount);
        $this->assertSame('18000.00', $discounted->final_fee);

        $pending = Enrollment::factory()->for($course)->pendingApproval()->create();
        $this->assertSame(EnrollmentStatus::PendingApproval, $pending->status);
        $this->assertSame(DiscountStatus::Pending, $pending->discount_status);
        $this->assertSame('6000.00', $pending->discount_amount);
        $this->assertSame('14000.00', $pending->final_fee);
        $this->assertSame('0.00', $pending->initial_payment);

        $scholarship = Enrollment::factory()->for($course)->scholarship()->create();
        $this->assertSame('0.00', $scholarship->final_fee);
        $this->assertNotNull($scholarship->discount_approved_by);
    }

    public function test_invoice_factories_keep_totals_internally_consistent(): void
    {
        $invoices = collect([
            Invoice::factory()->create(),
            Invoice::factory()->withTax('15')->create(),
            Invoice::factory()->create(['transfer_credit' => '1500.00']),
            Invoice::factory()->partiallyPaid()->create(),
            Invoice::factory()->paid()->create(),
            Invoice::factory()->withInstallments(3)->partiallyPaid()->create(),
        ])->map->fresh();

        foreach ($invoices as $invoice) {
            $expectedTotal = Money::add(Money::sub(Money::add($invoice->final_fee, $invoice->tax_amount), $invoice->transfer_credit), $invoice->adjustment_total);
            $this->assertSame($expectedTotal, $invoice->total_amount);
            $this->assertSame(Money::sub($invoice->total_amount, $invoice->paid_amount), $invoice->balance_due);
            $this->assertSame(Money::percent($invoice->final_fee, $invoice->tax_rate), $invoice->tax_amount);
            $this->assertSame(Money::sum($invoice->payments()->completed()->pluck('amount')), $invoice->paid_amount);

            $enrollment = $invoice->enrollment;
            $this->assertSame($enrollment->final_fee, $invoice->final_fee);
            $this->assertSame($enrollment->student_id, $invoice->student_id);
            $this->assertSame($enrollment->course_id, $invoice->course_id);
        }

        $this->assertSame(InvoiceStatus::Unpaid, $invoices[0]->status);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoices[3]->status);
        $this->assertSame(InvoiceStatus::Paid, $invoices[4]->status);
        $this->assertSame('0.00', $invoices[4]->balance_due);
    }

    public function test_invoice_with_installments_splits_the_balance_monthly(): void
    {
        $course = Course::factory()->create(['regular_fee' => '10000.00']);
        $enrollment = Enrollment::factory()->for($course)->create(['enrollment_date' => '2026-01-31']);
        $invoice = Invoice::factory()->for($enrollment)->withInstallments(3)->create()->fresh();

        $installments = $invoice->installments()->orderBy('installment_no')->get();
        $this->assertSame(['3333.33', '3333.33', '3333.34'], $installments->pluck('amount')->all());
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $installments->map(fn (Installment $i) => $i->due_date->toDateString())->all());
        $this->assertSame([1, 2, 3], $installments->pluck('installment_no')->all());
        $this->assertSame(PaymentPlan::Installment, $invoice->payment_plan);
        $this->assertSame('2026-04-30', $invoice->due_date->toDateString());
        $this->assertSame(3, $enrollment->fresh()->installment_count);
    }

    public function test_payment_factory_allocates_oldest_installments_first_and_recomputes_balances(): void
    {
        $course = Course::factory()->create(['regular_fee' => '9000.00']);
        $invoice = Invoice::factory()
            ->for(Enrollment::factory()->for($course)->state(['enrollment_date' => today()->toDateString()]))
            ->withInstallments(3)
            ->create();

        $payment = Payment::factory()->for($invoice)->create(['amount' => '4000.00']);

        $this->assertSame(['3000.00', '1000.00'], $payment->allocations()->orderBy('id')->pluck('amount')->all());
        $installments = $invoice->installments()->orderBy('installment_no')->get();
        $this->assertSame(InstallmentStatus::Paid, $installments[0]->status);
        $this->assertSame(InstallmentStatus::PartiallyPaid, $installments[1]->status);
        $this->assertSame('1000.00', $installments[1]->paid_amount);
        $this->assertSame(InstallmentStatus::Pending, $installments[2]->status);

        $invoice->refresh();
        $this->assertSame('4000.00', $invoice->paid_amount);
        $this->assertSame('5000.00', $invoice->balance_due);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);

        Payment::factory()->for($invoice)->voided()->create(['amount' => '1000.00']);
        $this->assertSame('4000.00', $invoice->refresh()->paid_amount, 'Voided payments never count.');
    }

    public function test_payment_allocation_factory_keeps_installment_and_invoice_in_sync(): void
    {
        $allocation = PaymentAllocation::factory()->create();

        $installment = $allocation->installment->fresh();
        $payment = $allocation->payment;
        $this->assertSame($payment->invoice_id, $installment->invoice_id);
        $this->assertSame($payment->amount, $allocation->amount);
        $this->assertSame($allocation->amount, $installment->paid_amount);
        $this->assertSame(InstallmentStatus::Paid, $installment->status);
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertSame($payment->amount, $payment->invoice->fresh()->paid_amount);
    }

    public function test_invoice_adjustment_factory_recomputes_the_invoice(): void
    {
        $course = Course::factory()->create(['regular_fee' => '12000.00']);
        $invoice = Invoice::factory()->for(Enrollment::factory()->for($course))->create();

        $waiver = InvoiceAdjustment::factory()->for($invoice)->create();
        $this->assertSame('-600.00', $waiver->amount);
        InvoiceAdjustment::factory()->for($invoice)->lateFee('200')->create();

        $invoice->refresh();
        $this->assertSame('-400.00', $invoice->adjustment_total);
        $this->assertSame('11600.00', $invoice->total_amount);
        $this->assertSame('11600.00', $invoice->balance_due);
    }

    public function test_posted_journal_entry_has_balanced_lines_and_matching_totals(): void
    {
        $entry = JournalEntry::factory()->voucherType(VoucherType::Receipt)->posted('2500')->create()->fresh();

        $this->assertSame(JournalStatus::Posted, $entry->status);
        $this->assertNotNull($entry->posted_at);
        $this->assertNotNull($entry->posted_by);
        $this->assertTrue($entry->isBalanced());
        $this->assertSame('2500.00', $entry->total_debit);
        $this->assertSame('2500.00', $entry->total_credit);
        $this->assertMatchesRegularExpression('/^RV-\d{4}-\d{5}$/', $entry->voucher_no);
        $this->assertTrue($entry->period->contains($entry->entry_date));

        $lines = $entry->lines()->orderBy('line_no')->get();
        $this->assertTrue($lines[0]->account->isCashLike(), 'A receipt debits a cash-like account.');
        $this->assertSame(AccountType::Income, $lines[1]->account->type);
    }

    public function test_journal_entry_with_lines_then_posted_uses_the_given_lines(): void
    {
        $cash = Account::factory()->cash()->create();
        $income = Account::factory()->income()->create();
        $student = Student::factory()->create();

        $entry = JournalEntry::factory()
            ->withLines([
                ['account' => $cash, 'debit' => '1200'],
                ['account' => $income->getKey(), 'credit' => '1200', 'student' => $student],
            ])
            ->posted()
            ->create()->fresh();

        $this->assertSame(2, $entry->lines()->count());
        $this->assertSame('1200.00', $entry->total_debit);
        $this->assertSame($student->getKey(), $entry->lines()->where('line_no', 2)->value('student_id'));
    }

    public function test_journal_entries_share_the_period_covering_their_date(): void
    {
        $first = JournalEntry::factory()->create(['entry_date' => '2026-11-05']);
        $second = JournalEntry::factory()->create(['entry_date' => '2026-11-28']);
        $third = JournalEntry::factory()->create(['entry_date' => '2026-12-01']);

        $this->assertSame($first->accounting_period_id, $second->accounting_period_id);
        $this->assertNotSame($first->accounting_period_id, $third->accounting_period_id);
        $this->assertSame('Nov 2026', $first->period->name);
        $this->assertSame('2026-2027', $first->period->fiscal_year);
        $this->assertSame('2026-11-30', $first->period->end_date->toDateString());
    }

    public function test_accounting_period_fiscal_year_follows_july_start(): void
    {
        $this->assertSame('2025-2026', AccountingPeriod::factory()->forMonth(2026, 6)->create()->fiscal_year);
        $this->assertSame('2026-2027', AccountingPeriod::factory()->forMonth(2026, 7)->create()->fiscal_year);
    }

    public function test_batch_states(): void
    {
        $full = Batch::factory()->full(4)->create();
        $this->assertSame(4, $full->capacity);
        $this->assertSame(4, $full->occupiedSeats());
        $this->assertFalse($full->hasAvailableSeats());
        $this->assertTrue($full->enrollments->every(fn (Enrollment $e) => $e->course_id === $full->course_id));

        $running = Batch::factory()->running()->create();
        $this->assertSame(BatchStatus::Running, $running->status);
        $this->assertTrue($running->start_date->isPast());

        $completed = Batch::factory()->completed()->create();
        $this->assertTrue($completed->end_date->isPast());
    }

    public function test_account_states(): void
    {
        $group = Account::factory()->group(AccountType::Asset)->create();
        $this->assertTrue($group->is_group);
        $this->assertNull($group->sub_type);

        $child = Account::factory()->childOf($group)->create();
        $this->assertSame($group->getKey(), $child->parent_id);
        $this->assertSame(AccountType::Asset, $child->type);
        $this->assertSame(AccountType::Asset, $child->sub_type->accountType());
        $this->assertMatchesRegularExpression('/^1\d{4}$/', $child->code);

        $this->assertTrue(Account::factory()->cash()->create()->isCashLike());
        $this->assertTrue(Account::factory()->bank()->create()->isCashLike());
        $this->assertFalse(Account::factory()->expense()->create()->isCashLike());
    }

    public function test_expense_states(): void
    {
        $approved = Expense::factory()->approved()->create(['payment_method' => PaymentMethod::Bkash]);
        $this->assertSame(ExpenseStatus::Approved, $approved->status);
        $this->assertNotNull($approved->approved_by);
        $this->assertTrue($approved->paymentAccount->isCashLike());
        $this->assertSame($approved->expense_date->toDateString(), $approved->paid_at->toDateString());

        $unpaid = Expense::factory()->approved()->unpaid()->create();
        $this->assertSame(ExpensePaymentStatus::Unpaid, $unpaid->payment_status);
        $this->assertNull($unpaid->payment_method);
        $this->assertNull($unpaid->paid_at);
        $this->assertNull($unpaid->payment_account_id);

        $rejected = Expense::factory()->rejected()->create();
        $this->assertNotNull($rejected->rejection_reason);
        $this->assertSame(AccountType::Expense, $rejected->category->account->type);
    }

    public function test_attendance_factories_respect_unique_day_constraints(): void
    {
        $enrollment = Enrollment::factory()->forBatch(Batch::factory()->running()->create())->create();
        $attendances = StudentAttendance::factory()->forEnrollment($enrollment)->count(5)->create();
        $this->assertCount(5, $attendances->map(fn (StudentAttendance $a) => $a->attendance_date->toDateString())->unique());

        $employee = Employee::factory()->create();
        $days = EmployeeAttendance::factory()->for($employee)->count(5)->create();
        $this->assertCount(5, $days->map(fn (EmployeeAttendance $a) => $a->attendance_date->toDateString())->unique());
        foreach ($days as $day) {
            $this->assertSame(in_array($day->status->value, ['present', 'late', 'half_day'], true), $day->check_in !== null);
        }
    }

    public function test_unique_name_pools_never_collide_in_large_batches(): void
    {
        $this->assertCount(70, Department::factory()->count(70)->create()->pluck('name')->unique());
        $this->assertCount(70, CourseCategory::factory()->count(70)->create()->pluck('slug')->unique());
        $this->assertCount(40, Designation::factory()->for(Department::factory())->count(40)->create()->pluck('name')->unique());
    }
}
