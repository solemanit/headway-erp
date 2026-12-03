<?php

namespace Tests\Unit\Models;

use App\Enums\AccountType;
use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\DurationUnit;
use App\Enums\EmploymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InstallmentStatus;
use App\Enums\JournalStatus;
use App\Enums\PaymentPlan;
use App\Enums\StudentStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DomainAttributesAndScopesTest extends TestCase
{
    use RefreshDatabase;

    public function test_money_columns_are_read_as_two_decimal_strings(): void
    {
        $course = Course::factory()->create(['regular_fee' => 15000]);
        $this->assertSame('15000.00', $course->fresh()->regular_fee);

        $employee = Employee::factory()->create(['basic_salary' => '35000.5']);
        $this->assertSame('35000.50', $employee->fresh()->basic_salary);

        $invoice = Invoice::factory()->for(Enrollment::factory()->for($course))->withTax('7.5')->create()->fresh();
        foreach (['regular_fee', 'discount_amount', 'final_fee', 'tax_rate', 'tax_amount', 'transfer_credit', 'adjustment_total', 'total_amount', 'paid_amount', 'balance_due'] as $column) {
            $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $invoice->{$column}, "invoices.{$column}");
        }
        $this->assertSame('1125.00', $invoice->tax_amount);
        $this->assertSame('16125.00', $invoice->total_amount);

        $adjustment = InvoiceAdjustment::factory()->for($invoice)->create(['amount' => '-250.5']);
        $this->assertSame('-250.50', $adjustment->fresh()->amount);

        $this->assertSame('1234.00', Payment::factory()->create(['amount' => 1234])->fresh()->amount);
        $this->assertSame('99.90', JournalLine::factory()->debit('99.9')->create()->fresh()->debit);
        $this->assertSame('12.50', Promotion::factory()->percentage('12.5')->create()->fresh()->discount_value);
        $this->assertSame('5000.00', Expense::factory()->create(['amount' => '5000'])->fresh()->amount);
        $this->assertSame('0.00', JournalEntry::factory()->create()->fresh()->total_debit);
    }

    public function test_sensitive_employee_fields_are_encrypted_hidden_and_masked_in_the_audit_trail(): void
    {
        $employee = Employee::factory()->create(['national_id' => '1990123456', 'bank_account_no' => '1051100012345']);

        $raw = DB::table('employees')->where('id', $employee->getKey())->first();
        $this->assertNotSame('1990123456', $raw->national_id);
        $this->assertStringNotContainsString('1990123456', $raw->national_id);
        $this->assertSame('1990123456', Crypt::decryptString($raw->national_id));
        $this->assertSame('1051100012345', Crypt::decryptString($raw->bank_account_no));

        $fresh = $employee->fresh();
        $this->assertSame('1990123456', $fresh->national_id);
        $this->assertSame('1051100012345', $fresh->bank_account_no);
        $this->assertArrayNotHasKey('national_id', $fresh->toArray());
        $this->assertArrayNotHasKey('bank_account_no', $fresh->toArray());

        $log = AuditLog::query()->where('auditable_type', $employee->getMorphClass())->where('event', 'created')->firstOrFail();
        $this->assertSame('********', $log->new_values['national_id']);
        $this->assertSame('********', $log->new_values['bank_account_no']);
    }

    public function test_enum_boolean_json_and_date_casts(): void
    {
        $batch = Batch::factory()->create([
            'class_days' => ['sat', 'mon', 'wed'],
            'start_date' => '2027-01-09',
            'start_time' => '9:30',
            'end_time' => '11:30:00',
        ])->fresh();

        $this->assertSame(['sat', 'mon', 'wed'], $batch->class_days);
        $this->assertSame(BatchStatus::Upcoming, $batch->status);
        $this->assertInstanceOf(CarbonImmutable::class, $batch->start_date);
        $this->assertSame('2027-01-09', $batch->start_date->toDateString());
        $this->assertSame('09:30:00', $batch->start_time);
        $this->assertSame('11:30:00', $batch->end_time);

        $course = Course::factory()->notDiscountEligible()->create()->fresh();
        $this->assertFalse($course->is_discount_eligible);
        $this->assertInstanceOf(DurationUnit::class, $course->duration_unit);
        $this->assertIsInt($course->duration);

        $attendance = EmployeeAttendance::factory()->present()->create(['check_in' => '8:55'])->fresh();
        $this->assertSame('08:55:00', $attendance->check_in);
    }

    public function test_date_columns_are_stored_as_plain_dates_so_boundary_queries_work_on_every_database(): void
    {
        $student = Student::factory()->create(['registration_date' => CarbonImmutable::parse('2026-12-31 18:45:00')]);

        $this->assertSame('2026-12-31', DB::table('students')->where('id', $student->getKey())->value('registration_date'));
        $this->assertTrue(Student::query()->whereBetween('registration_date', ['2026-12-01', '2026-12-31'])->whereKey($student->getKey())->exists());
        $this->assertTrue(Student::query()->where('registration_date', '2026-12-31')->exists());
        $this->assertFalse($student->fresh()->isDirty('registration_date'));

        $student->registration_date = '2026-12-31';
        $this->assertFalse($student->isDirty('registration_date'), 'Re-assigning the same date is not a change.');
    }

    public function test_model_defaults_are_available_before_refresh(): void
    {
        $course = Course::query()->create([
            'code' => 'TST-0001', 'name' => 'Test Course', 'duration' => 3, 'duration_unit' => DurationUnit::Months, 'regular_fee' => '1000',
        ]);

        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertTrue($course->is_discount_eligible);
        $this->assertSame(CourseStatus::Draft, $course->fresh()->status);

        $category = CourseCategory::query()->create(['name' => 'Cloud Computing & DevOps']);
        $this->assertSame('cloud-computing-devops', $category->slug);
        $this->assertTrue($category->is_active);
    }

    public function test_has_creator_stamps_the_authenticated_user_only_on_existing_columns(): void
    {
        $author = User::factory()->create();
        $editor = User::factory()->create();

        $this->actingAs($author);
        $student = Student::factory()->create();
        $this->assertSame($author->getKey(), $student->created_by);
        $this->assertSame($author->getKey(), $student->updated_by);

        $invoice = Invoice::factory()->create();
        $this->assertSame($author->getKey(), $invoice->created_by);
        $this->assertArrayNotHasKey('updated_by', $invoice->getAttributes());

        $this->actingAs($editor);
        $student->update(['notes' => 'Changed batch preference to evening.']);
        $this->assertSame($author->getKey(), $student->fresh()->created_by);
        $this->assertSame($editor->getKey(), $student->fresh()->updated_by);

        $explicit = Student::factory()->create(['created_by' => $author->getKey()]);
        $this->assertSame($author->getKey(), $explicit->created_by, 'An explicit value is never overwritten.');
    }

    public function test_has_creator_leaves_columns_empty_without_an_authenticated_user(): void
    {
        $student = Student::factory()->create();

        $this->assertNull($student->created_by);
        $this->assertNull($student->updated_by);
    }

    public function test_search_scopes(): void
    {
        $course = Course::factory()->create(['code' => 'WEB-7781', 'name' => 'Laravel Mastery']);
        Course::factory()->create(['code' => 'GD-1002', 'name' => 'Photoshop Basics']);
        $this->assertSame([$course->getKey()], Course::query()->search('7781')->pluck('id')->all());
        $this->assertSame([$course->getKey()], Course::query()->search('laravel')->pluck('id')->all());
        $this->assertSame(2, Course::query()->search('  ')->count());
        $this->assertSame(2, Course::query()->search(null)->count());

        $student = Student::factory()->create(['student_code' => 'HIT-2026-77777', 'name' => 'Nusrat Jahan', 'phone' => '01712345678', 'email' => 'nusrat.j@example.com']);
        Student::factory()->create(['name' => 'Rakib Hasan', 'phone' => '01898765432', 'email' => 'rakib@example.net']);
        foreach (['77777', 'nusrat', '01712345678', 'nusrat.j@'] as $term) {
            $this->assertSame([$student->getKey()], Student::query()->search($term)->pluck('id')->all(), "student search {$term}");
        }

        $employee = Employee::factory()->create(['employee_code' => 'EMP-5555', 'name' => 'Tanvir Ahmed', 'phone' => '01555000111', 'email' => 'tanvir@example.org']);
        foreach (['5555', 'tanvir ahmed', '01555000111', 'tanvir@'] as $term) {
            $this->assertSame([$employee->getKey()], Employee::query()->search($term)->pluck('id')->all(), "employee search {$term}");
        }

        $batch = Batch::factory()->create(['code' => 'B26-90001', 'name' => 'Evening Batch Alpha']);
        $this->assertSame([$batch->getKey()], Batch::query()->search('90001')->pluck('id')->all());
        $this->assertSame([$batch->getKey()], Batch::query()->search('alpha')->pluck('id')->all());

        $account = Account::factory()->create(['code' => '19876', 'name' => 'Petty Cash - Sylhet']);
        $this->assertSame([$account->getKey()], Account::query()->search('19876')->pluck('id')->all());
        $this->assertSame([$account->getKey()], Account::query()->search('sylhet')->pluck('id')->all());
    }

    public function test_active_scopes(): void
    {
        Course::factory()->create();
        Course::factory()->draft()->create();
        Course::factory()->archived()->create();
        $this->assertSame([CourseStatus::Active], Course::query()->active()->get()->pluck('status')->unique()->values()->all());

        Student::factory()->create();
        Student::factory()->inactive()->create();
        $this->assertSame(1, Student::query()->active()->count());

        Employee::factory()->create();
        Employee::factory()->resigned()->create();
        Employee::factory()->instructor()->create();
        $this->assertSame(2, Employee::query()->active()->count());
        $this->assertSame(EmploymentStatus::Active, Employee::query()->instructors()->firstOrFail()->employment_status);

        Batch::factory()->create();
        Batch::factory()->running()->create();
        Batch::factory()->completed()->create();
        Batch::factory()->cancelled()->create();
        $this->assertSame(2, Batch::query()->active()->count());

        Account::factory()->create();
        Account::factory()->inactive()->create();
        $this->assertSame(1, Account::query()->active()->count());

        $enrollment = Enrollment::factory()->create();
        $this->assertSame(EnrollmentStatus::Active, $enrollment->status);
        Enrollment::factory()->pendingApproval()->create();
        Enrollment::factory()->cancelled()->create();
        $this->assertSame(Enrollment::query()->where('status', 'active')->count(), Enrollment::query()->active()->count());
        $this->assertSame(Enrollment::query()->whereIn('status', ['active', 'pending_approval'])->count(), Enrollment::query()->current()->count());
    }

    public function test_course_thumbnail_url_uses_the_public_disk(): void
    {
        Storage::fake('public');

        $course = Course::factory()->create(['thumbnail_path' => 'course-thumbnails/laravel.webp']);
        $this->assertSame(Storage::disk('public')->url('course-thumbnails/laravel.webp'), $course->thumbnail_url);
        $this->assertNull(Course::factory()->create()->thumbnail_url);
    }

    public function test_installment_remaining_amount_and_overdue_flag(): void
    {
        $installment = Installment::factory()->upcoming()->create(['amount' => '3000.00', 'paid_amount' => '1250.50']);
        $this->assertSame('1749.50', $installment->remaining_amount);
        $this->assertFalse($installment->is_overdue);

        $cancelled = Installment::factory()->cancelled()->create(['amount' => '3000.00']);
        $this->assertSame('0.00', $cancelled->remaining_amount);

        $overdue = Installment::factory()->overdue()->create();
        $this->assertTrue($overdue->is_overdue);
        $this->assertTrue(Installment::query()->overdue()->whereKey($overdue->getKey())->exists());
        $this->assertFalse(Installment::query()->overdue()->whereKey($installment->getKey())->exists());
        $this->assertFalse(Installment::query()->open()->whereKey($cancelled->getKey())->exists());
    }

    public function test_invoice_is_overdue_matches_the_overdue_scope(): void
    {
        $pastDue = Invoice::factory()->create(['invoice_date' => today()->subDays(20)->toDateString(), 'due_date' => today()->subDays(13)->toDateString()]);
        $notYetDue = Invoice::factory()->create(['invoice_date' => today()->toDateString(), 'due_date' => today()->addDays(7)->toDateString()]);
        $dueToday = Invoice::factory()->create(['invoice_date' => today()->subDays(7)->toDateString(), 'due_date' => today()->toDateString()]);
        $paid = Invoice::factory()->paid()->create(['invoice_date' => today()->subDays(20)->toDateString(), 'due_date' => today()->subDays(13)->toDateString()]);
        $cancelled = Invoice::factory()->cancelled()->create(['invoice_date' => today()->subDays(20)->toDateString(), 'due_date' => today()->subDays(13)->toDateString()]);

        $withOverdueInstallment = Invoice::factory()
            ->for(Enrollment::factory()->state(['enrollment_date' => today()->subMonths(2)->toDateString()]))
            ->withInstallments(3)->create()->fresh();
        $withFutureInstallments = Invoice::factory()
            ->for(Enrollment::factory()->state(['enrollment_date' => today()->toDateString()]))
            ->withInstallments(3)->create()->fresh();

        $this->assertTrue($pastDue->fresh()->is_overdue);
        $this->assertFalse($notYetDue->fresh()->is_overdue);
        $this->assertFalse($dueToday->fresh()->is_overdue);
        $this->assertFalse($paid->fresh()->is_overdue);
        $this->assertFalse($cancelled->fresh()->is_overdue);
        $this->assertSame(PaymentPlan::Installment, $withOverdueInstallment->payment_plan);
        $this->assertTrue($withOverdueInstallment->is_overdue);
        $this->assertTrue($withOverdueInstallment->load('installments')->is_overdue, 'Same result from the loaded relation.');
        $this->assertFalse($withFutureInstallments->is_overdue);

        $this->assertEqualsCanonicalizing(
            [$pastDue->getKey(), $withOverdueInstallment->getKey()],
            Invoice::query()->overdue()->pluck('id')->all(),
        );
        $this->assertSame(Invoice::query()->whereIn('status', ['unpaid', 'partially_paid'])->count(), Invoice::query()->outstanding()->count());
    }

    public function test_batch_seat_helpers_and_their_query_cost(): void
    {
        $batch = Batch::factory()->create(['capacity' => 3]);
        Enrollment::factory()->forBatch($batch)->count(2)->create();
        Enrollment::factory()->forBatch($batch)->cancelled()->create();

        $this->assertSame(2, $batch->occupiedSeats());
        $this->assertSame(1, $batch->availableSeats());
        $this->assertTrue($batch->hasAvailableSeats());
        $this->assertFalse($batch->hasAvailableSeats(2));
        $this->assertTrue($batch->isOpen());

        $loaded = Batch::query()->withCount('activeEnrollments')->findOrFail($batch->getKey());
        DB::enableQueryLog();
        $this->assertSame(2, $loaded->occupiedSeats());
        $this->assertSame(1, $loaded->availableSeats());
        $this->assertCount(0, DB::getQueryLog(), 'withCount(activeEnrollments) avoids extra queries.');
        DB::disableQueryLog();
    }

    public function test_promotion_scopes(): void
    {
        $course = Course::factory()->create();
        $global = Promotion::factory()->create();
        $forCourse = Promotion::factory()->forCourse($course)->create();
        $otherCourse = Promotion::factory()->forCourse()->create();
        $expired = Promotion::factory()->expired()->create();
        $exhausted = Promotion::factory()->exhausted()->create();
        $inactive = Promotion::factory()->inactive()->create();

        $available = Promotion::query()->available()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$global->getKey(), $forCourse->getKey(), $otherCourse->getKey()], $available);
        $this->assertEqualsCanonicalizing(
            [$global->getKey(), $forCourse->getKey()],
            Promotion::query()->available()->forCourse($course->getKey())->pluck('id')->all(),
        );
        $this->assertFalse($exhausted->hasRemainingUses());
        $this->assertNotContains($expired->getKey(), $available);
        $this->assertNotContains($inactive->getKey(), $available);
    }

    public function test_accounting_scopes_and_helpers(): void
    {
        $period = AccountingPeriod::factory()->forMonth(2026, 12)->create();
        $this->assertTrue(AccountingPeriod::query()->covering(CarbonImmutable::parse('2026-12-31'))->whereKey($period->getKey())->exists());
        $this->assertFalse(AccountingPeriod::query()->covering(CarbonImmutable::parse('2027-01-01'))->whereKey($period->getKey())->exists());
        $this->assertTrue($period->contains(CarbonImmutable::parse('2026-12-01')));
        $this->assertTrue($period->isOpen());
        $this->assertSame(1, AccountingPeriod::query()->open()->count());

        $draft = JournalEntry::factory()->create(['entry_date' => '2026-12-05']);
        $posted = JournalEntry::factory()->posted()->create(['entry_date' => '2026-12-06']);
        $this->assertSame([$posted->getKey()], JournalEntry::query()->inLedger()->pluck('id')->all());
        $this->assertSame([$posted->getKey()], JournalEntry::query()->posted()->pluck('id')->all());
        $this->assertFalse($draft->isBalanced());
        $this->assertTrue($posted->isBalanced());
        $this->assertSame(JournalStatus::Draft, $draft->status);

        $group = Account::factory()->group(AccountType::Asset)->create();
        Account::factory()->cash()->childOf($group)->create();
        Account::factory()->inactive()->create();
        $this->assertSame(0, Account::query()->postable()->where('is_group', true)->count());
        $this->assertSame(0, Account::query()->postable()->where('is_active', false)->count());
        $this->assertTrue(Account::query()->roots()->whereKey($group->getKey())->exists());
        $this->assertTrue(Account::query()->cashLike()->get()->every(fn (Account $account) => $account->isCashLike()));
        $this->assertTrue(Account::query()->ofType(AccountType::Asset)->get()->every(fn (Account $account) => $account->type === AccountType::Asset));
    }

    public function test_student_status_and_expense_scopes(): void
    {
        Expense::factory()->approved()->unpaid()->create();
        Expense::factory()->approved()->create();
        Expense::factory()->create();

        $this->assertSame(2, Expense::query()->approved()->count());
        $this->assertSame(1, Expense::query()->approved()->unpaid()->count());
        $this->assertTrue(Expense::query()->where('status', 'pending')->firstOrFail()->isEditable());

        $this->assertSame(StudentStatus::Graduated, Student::factory()->graduated()->create()->fresh()->status);
        $this->assertSame(InstallmentStatus::Cancelled, Installment::factory()->cancelled()->create()->fresh()->status);
    }
}
