<?php

namespace Tests\Feature\Api\V1\Students;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\V1\Students\Concerns\BuildsStudentHistory;
use Tests\TestCase;

class StudentHistoryTest extends TestCase
{
    use BuildsStudentHistory, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    public function test_enrollment_history_is_newest_first_with_invoice_summaries(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();

        $response = $this->getJson("/api/v1/students/{$h['student']->id}/enrollments");

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.id', $h['enrollmentD']->id)
            ->assertJsonPath('data.0.enrollment_no', $h['enrollmentD']->enrollment_no)
            ->assertJsonPath('data.0.enrollment_date', '2026-11-01')
            ->assertJsonPath('data.0.course', ['id' => $h['courseD']->id, 'code' => 'NET-4001', 'name' => 'CCNA Routing & Switching'])
            ->assertJsonPath('data.0.batch', null)
            ->assertJsonPath('data.0.regular_fee', '10000.00')
            ->assertJsonPath('data.0.discount_type', 'percentage')
            ->assertJsonPath('data.0.discount_amount', '3000.00')
            ->assertJsonPath('data.0.final_fee', '7000.00')
            ->assertJsonPath('data.0.status', 'pending_approval')
            ->assertJsonPath('data.0.status_label', 'Pending Approval')
            ->assertJsonPath('data.0.invoice', null)
            ->assertJsonPath('data.1.id', $h['enrollmentB']->id)
            ->assertJsonPath('data.1.invoice', [
                'id' => $h['invoiceB']->id,
                'invoice_no' => $h['invoiceB']->invoice_no,
                'total_amount' => '8000.00',
                'paid_amount' => '8000.00',
                'balance_due' => '0.00',
                'status' => 'paid',
                'status_label' => 'Paid',
            ])
            ->assertJsonPath('data.2.id', $h['enrollmentA']->id)
            ->assertJsonPath('data.2.batch', ['id' => $h['batch']->id, 'code' => 'B26-1001', 'name' => 'Evening Batch 1001'])
            ->assertJsonPath('data.2.regular_fee', '12500.75')
            ->assertJsonPath('data.2.discount_amount', '0.00')
            ->assertJsonPath('data.2.final_fee', '12500.75')
            ->assertJsonPath('data.2.payment_plan', 'full')
            ->assertJsonPath('data.2.invoice.total_amount', '12500.75')
            ->assertJsonPath('data.2.invoice.paid_amount', '4000.25')
            ->assertJsonPath('data.2.invoice.balance_due', '8500.50')
            ->assertJsonPath('data.2.invoice.status', 'partially_paid')
            ->assertJsonPath('data.3.id', $h['enrollmentC']->id)
            ->assertJsonPath('data.3.status', 'cancelled')
            ->assertJsonPath('data.3.invoice.status', 'cancelled');
    }

    public function test_history_still_shows_deleted_courses_and_batches(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();
        $h['batch']->delete();
        $h['courseA']->delete();

        $this->assertApiSuccess($this->getJson("/api/v1/students/{$h['student']->id}/enrollments"))
            ->assertJsonPath('data.2.course.code', 'WEB-1001')
            ->assertJsonPath('data.2.batch.code', 'B26-1001');

        $this->assertApiSuccess($this->getJson("/api/v1/students/{$h['student']->id}/invoices"))
            ->assertJsonPath('data.1.course.code', 'WEB-1001');
    }

    public function test_invoice_history_is_newest_first_with_overdue_flags(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();

        $response = $this->getJson("/api/v1/students/{$h['student']->id}/invoices");

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0', [
                'id' => $h['invoiceB']->id,
                'invoice_no' => $h['invoiceB']->invoice_no,
                'invoice_date' => '2026-10-01',
                'due_date' => '2026-10-08',
                'enrollment' => ['id' => $h['enrollmentB']->id, 'enrollment_no' => $h['enrollmentB']->enrollment_no],
                'course' => ['id' => $h['courseB']->id, 'code' => 'GD-2001', 'name' => 'Professional Graphic Design'],
                'total_amount' => '8000.00',
                'paid_amount' => '8000.00',
                'balance_due' => '0.00',
                'status' => 'paid',
                'status_label' => 'Paid',
                'is_overdue' => false,
            ])
            ->assertJsonPath('data.1.id', $h['invoiceA']->id)
            ->assertJsonPath('data.1.due_date', '2026-09-08')
            ->assertJsonPath('data.1.total_amount', '12500.75')
            ->assertJsonPath('data.1.paid_amount', '4000.25')
            ->assertJsonPath('data.1.balance_due', '8500.50')
            ->assertJsonPath('data.1.status', 'partially_paid')
            ->assertJsonPath('data.1.status_label', 'Partially Paid')
            ->assertJsonPath('data.1.is_overdue', true)
            ->assertJsonPath('data.2.id', $h['invoiceC']->id)
            ->assertJsonPath('data.2.status', 'cancelled')
            ->assertJsonPath('data.2.is_overdue', false);
    }

    public function test_installment_invoices_are_overdue_only_with_an_overdue_installment(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create();
        $late = Enrollment::factory()->for($student)->for(Course::factory()->create(['regular_fee' => '9000.00']))
            ->create(['enrollment_date' => '2026-10-15']);
        $onTime = Enrollment::factory()->for($student)->for(Course::factory()->create(['regular_fee' => '6000.00']))
            ->create(['enrollment_date' => '2026-11-20']);
        $lateInvoice = Invoice::factory()->for($late)->withInstallments(3)->create();
        $onTimeInvoice = Invoice::factory()->for($onTime)->withInstallments(3)->create();

        $response = $this->getJson("/api/v1/students/{$student->id}/invoices");

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.0.id', $onTimeInvoice->id)
            ->assertJsonPath('data.0.due_date', '2027-02-20')
            ->assertJsonPath('data.0.is_overdue', false)
            ->assertJsonPath('data.1.id', $lateInvoice->id)
            ->assertJsonPath('data.1.due_date', '2027-01-15')
            ->assertJsonPath('data.1.is_overdue', true);
    }

    public function test_invoice_history_runs_a_constant_number_of_queries(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();
        $url = "/api/v1/students/{$h['student']->id}/invoices";
        $this->getJson($url)->assertOk();

        $before = $this->countQueries(fn () => $this->getJson($url)->assertJsonCount(3, 'data'));

        $enrollment = Enrollment::factory()->for($h['student'])->for(Course::factory()->create(['regular_fee' => '4500.00']))
            ->create(['enrollment_date' => '2026-07-01']);
        Invoice::factory()->for($enrollment)->withInstallments(2)->partiallyPaid()->create();

        $after = $this->countQueries(fn () => $this->getJson($url)->assertJsonCount(4, 'data'));

        $this->assertSame($before, $after);
    }

    public function test_payment_history_lists_completed_and_voided_payments(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();

        $response = $this->getJson("/api/v1/students/{$h['student']->id}/payments");

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $h['paymentB']->id)
            ->assertJsonPath('data.0.receipt_no', $h['paymentB']->receipt_no)
            ->assertJsonPath('data.0.transaction_ref', $h['paymentB']->transaction_ref)
            ->assertJsonPath('data.0.payment_date', '2026-10-02')
            ->assertJsonPath('data.0.amount', '8000.00')
            ->assertJsonPath('data.0.payment_method', 'cash')
            ->assertJsonPath('data.0.payment_method_label', 'Cash')
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('data.0.status_label', 'Completed')
            ->assertJsonPath('data.0.invoice', ['id' => $h['invoiceB']->id, 'invoice_no' => $h['invoiceB']->invoice_no])
            ->assertJsonPath('data.0.course', ['id' => $h['courseB']->id, 'code' => 'GD-2001', 'name' => 'Professional Graphic Design'])
            ->assertJsonPath('data.0.voided_at', null)
            ->assertJsonPath('data.1.id', $h['voidedPayment']->id)
            ->assertJsonPath('data.1.amount', '1000.00')
            ->assertJsonPath('data.1.status', 'voided')
            ->assertJsonPath('data.1.status_label', 'Voided')
            ->assertJsonPath('data.1.void_reason', 'Payment recorded against the wrong student.')
            ->assertJsonPath('data.2.id', $h['paymentA']->id)
            ->assertJsonPath('data.2.amount', '4000.25')
            ->assertJsonPath('data.2.payment_method', 'bkash')
            ->assertJsonPath('data.2.payment_method_label', 'bKash')
            ->assertJsonPath('data.2.method_reference', $h['paymentA']->method_reference)
            ->assertJsonPath('data.2.invoice.invoice_no', $h['invoiceA']->invoice_no)
            ->assertJsonPath('data.2.course.code', 'WEB-1001');

        $this->assertNotNull($response->json('data.1.voided_at'));
    }

    public function test_history_is_paginated(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory();

        $this->assertApiSuccess($this->getJson("/api/v1/students/{$h['student']->id}/enrollments?per_page=3&page=2"))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $h['enrollmentC']->id)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.per_page', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_other_students_records_are_never_included(): void
    {
        $this->actingAsRole('Admission Officer');
        $this->studentWithHistory();
        $student = Student::factory()->create();

        foreach (['enrollments', 'invoices', 'payments'] as $list) {
            $this->assertApiSuccess($this->getJson("/api/v1/students/{$student->id}/{$list}"))
                ->assertJsonCount(0, 'data')
                ->assertJsonPath('meta.total', 0);
        }
    }

    public function test_each_history_needs_students_view_and_the_matching_permission(): void
    {
        $h = $this->studentWithHistory();
        $base = "/api/v1/students/{$h['student']->id}";

        $this->actingAsRole('Instructor');
        $this->assertApiSuccess($this->getJson("{$base}/enrollments"));
        $this->assertApiError($this->getJson("{$base}/invoices"), 403);
        $this->assertApiError($this->getJson("{$base}/payments"), 403);

        $this->actingAsUserWithPermissions(['enrollments.view', 'invoices.view', 'payments.view']);
        $this->assertApiError($this->getJson("{$base}/enrollments"), 403);
        $this->assertApiError($this->getJson("{$base}/invoices"), 403);
        $this->assertApiError($this->getJson("{$base}/payments"), 403);

        $this->actingAsUserWithPermissions(['students.view', 'payments.view']);
        $this->assertApiError($this->getJson("{$base}/invoices"), 403);
        $this->assertApiSuccess($this->getJson("{$base}/payments"));

        $this->actingAsRole('Accountant');
        $this->assertApiSuccess($this->getJson("{$base}/enrollments"));
        $this->assertApiSuccess($this->getJson("{$base}/invoices"));
        $this->assertApiSuccess($this->getJson("{$base}/payments"));
    }

    public function test_history_requires_authentication_and_an_existing_student(): void
    {
        $student = Student::factory()->create();
        $deleted = Student::factory()->create();
        $deleted->delete();

        foreach (['enrollments', 'invoices', 'payments'] as $list) {
            $this->assertApiError($this->getJson("/api/v1/students/{$student->id}/{$list}"), 401);
        }

        $this->actingAsRole('Accountant');
        foreach (['enrollments', 'invoices', 'payments'] as $list) {
            $this->assertApiError($this->getJson("/api/v1/students/{$deleted->id}/{$list}"), 404);
        }
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
