<?php

namespace Tests\Unit\Models;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\PaymentReminder;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_relationships(): void
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->for($department)->create();
        $employee = Employee::factory()->withUser()->for($department)->for($designation)->create();
        $user = $employee->user;

        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->employee->is($employee), 'User::employee() (owned by Auth) resolves the inverse.');
        $this->assertTrue($employee->department->is($department));
        $this->assertTrue($employee->designation->is($designation));
        $this->assertTrue($designation->department->is($department));
        $this->assertTrue($department->designations->contains($designation));
        $this->assertTrue($department->employees->contains($employee));
        $this->assertTrue($designation->employees->contains($employee));

        $attendance = EmployeeAttendance::factory()->for($employee)->create();
        $this->assertTrue($employee->attendances->contains($attendance));
        $this->assertTrue($attendance->employee->is($employee));
        $this->assertInstanceOf(User::class, $attendance->recorder);

        $expense = Expense::factory()->forEmployee($employee)->create();
        $this->assertTrue($employee->expenses->contains($expense));
        $this->assertTrue($expense->employee->is($employee));
    }

    public function test_course_relationships(): void
    {
        $course = Course::factory()->withStaff()->create();
        $module = CourseModule::factory()->for($course)->create();
        $document = CourseDocument::factory()->forModule($module)->create();
        $batch = Batch::factory()->for($course)->create(['instructor_id' => $course->instructor_id]);
        $enrollment = Enrollment::factory()->forBatch($batch)->create();
        $promotion = Promotion::factory()->forCourse($course)->create();
        $invoice = Invoice::factory()->for($enrollment)->create();

        $this->assertTrue($course->category->courses->contains($course));
        $this->assertTrue($course->instructor->coursesAsInstructor->contains($course));
        $this->assertTrue($course->coordinator->coordinatedCourses->contains($course));
        $this->assertTrue($course->modules->contains($module));
        $this->assertTrue($module->course->is($course));
        $this->assertTrue($course->documents->contains($document));
        $this->assertTrue($module->documents->contains($document));
        $this->assertTrue($document->course->is($course));
        $this->assertTrue($document->module->is($module));
        $this->assertInstanceOf(User::class, $document->uploader);
        $this->assertTrue($course->batches->contains($batch));
        $this->assertTrue($course->enrollments->contains($enrollment));
        $this->assertTrue($course->promotions->contains($promotion));
        $this->assertTrue($promotion->course->is($course));
        $this->assertTrue($course->invoices->contains($invoice));

        $this->assertTrue($batch->course->is($course));
        $this->assertTrue($batch->instructor->is($course->instructor));
        $this->assertTrue($batch->instructor->batches->contains($batch));
        $this->assertTrue($batch->enrollments->contains($enrollment));
        $this->assertTrue($batch->activeEnrollments->contains($enrollment));
        $this->assertTrue($enrollment->instructor->instructedEnrollments->contains($enrollment));

        $promoted = Enrollment::factory()->for($course)->create(['promotion_id' => $promotion->getKey()]);
        $this->assertTrue($promotion->enrollments->contains($promoted));
        $this->assertTrue($promoted->promotion->is($promotion));
    }

    public function test_student_enrollment_and_billing_relationships(): void
    {
        $student = Student::factory()->create();
        $batch = Batch::factory()->running()->create();
        $enrollment = Enrollment::factory()->for($student)->forBatch($batch)->create();
        $invoice = Invoice::factory()->for($enrollment)->withInstallments(2)->partiallyPaid()->create();
        $payment = $invoice->payments()->firstOrFail();
        $installment = $invoice->installments()->orderBy('installment_no')->firstOrFail();
        $allocation = $payment->allocations()->firstOrFail();
        $adjustment = InvoiceAdjustment::factory()->for($invoice)->create();
        $attendance = StudentAttendance::factory()->forEnrollment($enrollment)->create();
        $reminder = PaymentReminder::factory()->for($installment)->manual()->create(['student_id' => $student->getKey()]);

        $this->assertTrue($enrollment->student->is($student));
        $this->assertTrue($enrollment->course->is($batch->course));
        $this->assertTrue($enrollment->batch->is($batch));
        $this->assertTrue($enrollment->invoice->is($invoice));
        $this->assertTrue($enrollment->installments->contains($installment));
        $this->assertTrue($enrollment->payments->contains($payment));
        $this->assertTrue($enrollment->attendances->contains($attendance));

        $this->assertTrue($student->enrollments->contains($enrollment));
        $this->assertTrue($student->invoices->contains($invoice));
        $this->assertTrue($student->payments->contains($payment));
        $this->assertTrue($student->installments->contains($installment));
        $this->assertTrue($student->attendances->contains($attendance));
        $this->assertTrue($student->paymentReminders->contains($reminder));

        $this->assertTrue($invoice->enrollment->is($enrollment));
        $this->assertTrue($invoice->student->is($student));
        $this->assertTrue($invoice->course->is($batch->course));
        $this->assertCount(2, $invoice->installments);
        $this->assertTrue($invoice->payments->contains($payment));
        $this->assertTrue($invoice->adjustments->contains($adjustment));
        $this->assertTrue($adjustment->invoice->is($invoice));
        $this->assertInstanceOf(User::class, $adjustment->approver);

        $this->assertTrue($installment->invoice->is($invoice));
        $this->assertTrue($installment->enrollment->is($enrollment));
        $this->assertTrue($installment->student->is($student));
        $this->assertTrue($installment->allocations->contains($allocation));
        $this->assertTrue($installment->payments->contains($payment));
        $this->assertSame($allocation->amount, Money::of($installment->payments->first()->pivot->amount));
        $this->assertTrue($installment->reminders->contains($reminder));

        $this->assertTrue($payment->invoice->is($invoice));
        $this->assertTrue($payment->enrollment->is($enrollment));
        $this->assertTrue($payment->student->is($student));
        $this->assertTrue($payment->allocations->contains($allocation));
        $this->assertTrue($payment->installments->contains($installment));
        $this->assertTrue($payment->depositAccount->depositedPayments->contains($payment));
        $this->assertInstanceOf(User::class, $payment->receivedBy);
        $this->assertTrue($allocation->payment->is($payment));
        $this->assertTrue($allocation->installment->is($installment));

        $this->assertTrue($reminder->installment->is($installment));
        $this->assertTrue($reminder->student->is($student));
        $this->assertInstanceOf(User::class, $reminder->sender);

        $this->assertTrue($attendance->batch->is($batch));
        $this->assertTrue($attendance->enrollment->is($enrollment));
        $this->assertTrue($attendance->student->is($student));
        $this->assertTrue($batch->attendances->contains($attendance));
    }

    public function test_enrollment_transfer_cancellation_and_approval_links(): void
    {
        $approver = User::factory()->create();
        $from = Enrollment::factory()->cancelled()->create(['discount_approved_by' => $approver->getKey()]);
        $to = Enrollment::factory()->create(['transferred_from_id' => $from->getKey(), 'student_id' => $from->student_id]);
        $from->update(['transferred_to_id' => $to->getKey()]);

        $this->assertTrue($to->transferredFrom->is($from));
        $this->assertTrue($from->fresh()->transferredTo->is($to));
        $this->assertTrue($from->discountApprover->is($approver));
        $this->assertInstanceOf(User::class, $from->canceller);

        $voided = Payment::factory()->voided()->create();
        $this->assertInstanceOf(User::class, $voided->voidedBy);

        $cancelled = Invoice::factory()->cancelled()->create();
        $this->assertInstanceOf(User::class, $cancelled->canceller);
    }

    public function test_accounting_relationships(): void
    {
        $group = Account::factory()->group()->create();
        $child = Account::factory()->childOf($group)->create();
        $this->assertTrue($child->parent->is($group));
        $this->assertTrue($group->children->contains($child));

        $period = AccountingPeriod::factory()->closed()->create();
        $this->assertInstanceOf(User::class, $period->closedBy);

        $payment = Payment::factory()->create();
        $original = JournalEntry::factory()->voucherType(VoucherType::Receipt)->posted('1000')->create([
            'source_type' => $payment->getMorphClass(),
            'source_id' => $payment->getKey(),
            'source_event' => 'payment.received',
            'is_system' => true,
        ]);
        $reversal = JournalEntry::factory()->posted('1000')->create([
            'reversal_of_id' => $original->getKey(),
            'source_type' => $payment->getMorphClass(),
            'source_id' => $payment->getKey(),
            'source_event' => 'payment.voided',
        ]);
        $original->update([
            'status' => JournalStatus::Reversed,
            'reversed_by_entry_id' => $reversal->getKey(),
            'reversed_at' => now(),
            'reversal_reason' => 'Payment voided.',
        ]);
        $payment->update(['journal_entry_id' => $original->getKey()]);

        $line = $original->lines()->firstOrFail();
        $this->assertTrue($line->journalEntry->is($original));
        $this->assertTrue($line->account->lines->contains($line));
        $this->assertCount(2, $original->lines);
        $this->assertTrue($original->period->journalEntries->contains($original));
        $this->assertInstanceOf(User::class, $original->postedBy);
        $this->assertTrue($original->source->is($payment));
        $this->assertTrue($reversal->reversalOf->is($original));
        $this->assertTrue($original->fresh()->reversedBy->is($reversal));
        $this->assertTrue($original->reversal->is($reversal));
        $this->assertTrue($payment->fresh()->journalEntry->is($original));
        $this->assertCount(2, $payment->journalEntries);

        $student = Student::factory()->create();
        $draft = JournalEntry::factory()->create();
        $studentLine = JournalLine::factory()->for($draft)->create(['student_id' => $student->getKey()]);
        $this->assertTrue($studentLine->student->is($student));
        $this->assertTrue($student->journalLines->contains($studentLine));

        $invoice = Invoice::factory()->create();
        $issued = JournalEntry::factory()->create(['source_type' => $invoice->getMorphClass(), 'source_id' => $invoice->getKey(), 'source_event' => 'invoice.issued']);
        $this->assertTrue($invoice->journalEntries->contains($issued));
        $this->assertTrue($issued->source->is($invoice));
    }

    public function test_expense_relationships(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $category = ExpenseCategory::factory()->create();
        $expense = Expense::factory()->for($category, 'category')->approved()->create();
        $rejected = Expense::factory()->for($category, 'category')->rejected()->create();
        $entry = JournalEntry::factory()->posted()->create(['source_type' => $expense->getMorphClass(), 'source_id' => $expense->getKey(), 'source_event' => 'expense.approved']);
        $paymentEntry = JournalEntry::factory()->posted()->create(['source_type' => $expense->getMorphClass(), 'source_id' => $expense->getKey(), 'source_event' => 'expense.paid']);
        $expense->update(['journal_entry_id' => $entry->getKey(), 'payment_journal_entry_id' => $paymentEntry->getKey()]);
        $expense->refresh();

        $this->assertTrue($expense->category->is($category));
        $this->assertTrue($category->expenses->contains($expense));
        $this->assertTrue($category->account->expenseCategories->contains($category));
        $this->assertTrue($expense->paymentAccount->paidExpenses->contains($expense));
        $this->assertTrue($expense->journalEntry->is($entry));
        $this->assertTrue($expense->paymentJournalEntry->is($paymentEntry));
        $this->assertCount(2, $expense->journalEntries);
        $this->assertTrue($expense->creator->is($user));
        $this->assertTrue($expense->updater->is($user));
        $this->assertInstanceOf(User::class, $expense->approver);
        $this->assertInstanceOf(User::class, $rejected->rejecter);
    }

    public function test_creator_relationships_resolve_to_the_acting_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $models = [
            Employee::factory()->create(), Course::factory()->create(), Promotion::factory()->create(),
            Batch::factory()->create(), Student::factory()->create(), Account::factory()->create(),
            JournalEntry::factory()->create(), Enrollment::factory()->create(), Invoice::factory()->create(),
            InvoiceAdjustment::factory()->create(), Expense::factory()->create(),
        ];

        foreach ($models as $model) {
            $this->assertTrue($model->creator->is($user), $model::class.'::creator()');
        }

        foreach ([Employee::class, Course::class, Batch::class, Student::class, JournalEntry::class, Enrollment::class, Expense::class] as $class) {
            $this->assertTrue($class::query()->firstOrFail()->updater->is($user), $class.'::updater()');
        }
    }
}
