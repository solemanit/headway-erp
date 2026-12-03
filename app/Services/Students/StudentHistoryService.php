<?php

namespace App\Services\Students;

use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * A student's academic and financial history (newest first, paginated) and the
 * profile summary. Related courses and batches are loaded even when they have
 * since been soft-deleted, so history never shows blanks.
 */
class StudentHistoryService
{
    /**
     * @return array{enrollments_count: int, active_enrollments_count: int, total_billed: string, total_paid: string, total_due: string}
     */
    public function summary(Student $student): array
    {
        $enrollments = Enrollment::query()
            ->toBase()
            ->where('student_id', $student->getKey())
            ->selectRaw('COUNT(*) AS enrollments_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS active_enrollments_count', [EnrollmentStatus::Active->value])
            ->first();

        // Billed excludes cancelled invoices; due is the open balance of unpaid / partially paid ones.
        $invoices = Invoice::query()
            ->toBase()
            ->where('student_id', $student->getKey())
            ->selectRaw('COALESCE(SUM(CASE WHEN status <> ? THEN total_amount ELSE 0 END), 0) AS total_billed', [InvoiceStatus::Cancelled->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status IN (?, ?) THEN balance_due ELSE 0 END), 0) AS total_due', [
                InvoiceStatus::Unpaid->value,
                InvoiceStatus::PartiallyPaid->value,
            ])
            ->first();

        $paid = Payment::query()
            ->where('student_id', $student->getKey())
            ->completed()
            ->sum('amount');

        return [
            'enrollments_count' => (int) ($enrollments->enrollments_count ?? 0),
            'active_enrollments_count' => (int) ($enrollments->active_enrollments_count ?? 0),
            'total_billed' => Money::of($invoices->total_billed ?? 0),
            'total_paid' => Money::of($paid),
            'total_due' => Money::of($invoices->total_due ?? 0),
        ];
    }

    /** @return LengthAwarePaginator<int, Enrollment> */
    public function enrollments(Student $student, int $perPage): LengthAwarePaginator
    {
        return $student->enrollments()
            ->with([
                'course' => $this->courseColumns(...),
                'batch' => fn (Relation $batch) => $batch->withTrashed()->select(['id', 'code', 'name', 'status']),
                'invoice' => fn (Relation $invoice) => $invoice->select([
                    'id', 'enrollment_id', 'invoice_no', 'total_amount', 'paid_amount', 'balance_due', 'status',
                ]),
            ])
            ->orderByDesc('enrollment_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Invoices with their overdue flag. Only the overdue installments are eager
     * loaded: Invoice::is_overdue reads the loaded relation, so this answers the
     * flag without one query per invoice.
     *
     * @return LengthAwarePaginator<int, Invoice>
     */
    public function invoices(Student $student, int $perPage): LengthAwarePaginator
    {
        return $student->invoices()
            ->with([
                'course' => $this->courseColumns(...),
                'enrollment:id,enrollment_no',
                'installments' => fn (Relation $installments) => $installments->overdue(),
            ])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return LengthAwarePaginator<int, Payment> */
    public function payments(Student $student, int $perPage): LengthAwarePaginator
    {
        return $student->payments()
            ->with([
                'invoice' => fn (Relation $invoice) => $invoice
                    ->select(['id', 'invoice_no', 'course_id'])
                    ->with(['course' => $this->courseColumns(...)]),
            ])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @param  Relation<*, *, *>|Builder<*>  $course */
    private function courseColumns(Relation|Builder $course): void
    {
        $course->withTrashed()->select(['id', 'code', 'name']);
    }
}
