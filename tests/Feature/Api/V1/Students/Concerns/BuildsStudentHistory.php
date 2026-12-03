<?php

namespace Tests\Feature\Api\V1\Students\Concerns;

use App\Enums\PaymentMethod;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;

/**
 * A student with a realistic, fully known history (tests freeze "today" at 2026-12-03).
 * Codes below are for the first history of a test; later ones count up (WEB-1002, ...):
 *
 *   A  WEB-1001  2026-09-01  batch B26-1001, fee 12500.75, invoice A: paid 4000.25 (+ a voided 1000.00), due 8500.50, overdue
 *   B  GD-2001   2026-10-01  fee 8000.00, invoice B fully paid
 *   C  DM-3001   2026-08-01  fee 5000.00, invoice C cancelled (enrollment cancelled)
 *   D  NET-4001  2026-11-01  fee 10000.00, 30% special-approval discount pending (no invoice)
 *
 * Summary: 4 enrollments (2 active), billed 20500.75, paid 12000.25, due 8500.50.
 */
trait BuildsStudentHistory
{
    /** Number of histories built in the current test (keeps course and batch codes unique). */
    private int $historiesBuilt = 0;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{student: Student, courseA: Course, courseB: Course, courseC: Course, courseD: Course, batch: Batch, enrollmentA: Enrollment, enrollmentB: Enrollment, enrollmentC: Enrollment, enrollmentD: Enrollment, invoiceA: Invoice, invoiceB: Invoice, invoiceC: Invoice, paymentA: Payment, voidedPayment: Payment, paymentB: Payment}
     */
    protected function studentWithHistory(array $attributes = []): array
    {
        $student = Student::factory()->create($attributes);
        $n = $this->historiesBuilt++;

        $courseA = Course::factory()->create(['code' => 'WEB-'.(1001 + $n), 'name' => 'Laravel & PHP Web Application Development', 'regular_fee' => '12500.75']);
        $courseB = Course::factory()->create(['code' => 'GD-'.(2001 + $n), 'name' => 'Professional Graphic Design', 'regular_fee' => '8000.00']);
        $courseC = Course::factory()->create(['code' => 'DM-'.(3001 + $n), 'name' => 'Complete Digital Marketing', 'regular_fee' => '5000.00']);
        $courseD = Course::factory()->create(['code' => 'NET-'.(4001 + $n), 'name' => 'CCNA Routing & Switching', 'regular_fee' => '10000.00']);

        $batch = Batch::factory()->for($courseA)->running()->create(['code' => 'B26-'.(1001 + $n), 'name' => 'Evening Batch '.(1001 + $n)]);

        $enrollmentA = Enrollment::factory()->forBatch($batch)->for($student)->create(['enrollment_date' => '2026-09-01']);
        $enrollmentB = Enrollment::factory()->for($student)->for($courseB)->create(['enrollment_date' => '2026-10-01']);
        $enrollmentC = Enrollment::factory()->for($student)->for($courseC)->create(['enrollment_date' => '2026-08-01']);
        $enrollmentD = Enrollment::factory()->pendingApproval()->for($student)->for($courseD)->create(['enrollment_date' => '2026-11-01']);

        $invoiceA = Invoice::factory()->for($enrollmentA)->create();
        $invoiceB = Invoice::factory()->for($enrollmentB)->create();
        $invoiceC = Invoice::factory()->cancelled()->for($enrollmentC)->create();

        $paymentA = Payment::factory()->for($invoiceA)->method(PaymentMethod::Bkash)
            ->create(['amount' => '4000.25', 'payment_date' => '2026-09-05']);
        $voidedPayment = Payment::factory()->for($invoiceA)->voided()->method(PaymentMethod::Cash)
            ->create(['amount' => '1000.00', 'payment_date' => '2026-09-10']);
        $paymentB = Payment::factory()->for($invoiceB)->method(PaymentMethod::Cash)
            ->create(['amount' => '8000.00', 'payment_date' => '2026-10-02']);

        return [
            'student' => $student,
            'courseA' => $courseA,
            'courseB' => $courseB,
            'courseC' => $courseC,
            'courseD' => $courseD,
            'batch' => $batch,
            'enrollmentA' => $enrollmentA->refresh(),
            'enrollmentB' => $enrollmentB->refresh(),
            'enrollmentC' => $enrollmentC->refresh(),
            'enrollmentD' => $enrollmentD->refresh(),
            'invoiceA' => $invoiceA->refresh(),
            'invoiceB' => $invoiceB->refresh(),
            'invoiceC' => $invoiceC->refresh(),
            'paymentA' => $paymentA,
            'voidedPayment' => $voidedPayment,
            'paymentB' => $paymentB,
        ];
    }

    /** A student with one partially paid invoice, leaving $due outstanding. */
    protected function studentOwing(string $fee, string $paid, array $attributes = []): Student
    {
        $student = Student::factory()->create($attributes);
        $course = Course::factory()->create(['regular_fee' => $fee]);
        $enrollment = Enrollment::factory()->for($student)->for($course)->create(['enrollment_date' => '2026-11-15']);
        $invoice = Invoice::factory()->for($enrollment)->create();

        if ($paid !== '0.00') {
            Payment::factory()->for($invoice)->create(['amount' => $paid, 'payment_date' => '2026-11-20']);
        }

        return $student;
    }
}
