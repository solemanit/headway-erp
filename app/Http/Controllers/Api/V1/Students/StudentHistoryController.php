<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\Students\StudentEnrollmentResource;
use App\Http\Resources\V1\Students\StudentInvoiceResource;
use App\Http\Resources\V1\Students\StudentPaymentResource;
use App\Models\Student;
use App\Services\Students\StudentHistoryService;
use Illuminate\Http\JsonResponse;

/**
 * A student's enrollment, invoice and payment history (newest first,
 * ?page=&per_page=). Each list needs students.view plus the matching
 * enrollments.view / invoices.view / payments.view permission.
 */
class StudentHistoryController extends ApiController
{
    public function __construct(private readonly StudentHistoryService $history) {}

    /** GET /students/{student}/enrollments */
    public function enrollments(Student $student): JsonResponse
    {
        $this->authorize('viewEnrollments', $student);

        return $this->paginated(StudentEnrollmentResource::collection(
            $this->history->enrollments($student, $this->perPage()),
        ));
    }

    /** GET /students/{student}/invoices */
    public function invoices(Student $student): JsonResponse
    {
        $this->authorize('viewInvoices', $student);

        return $this->paginated(StudentInvoiceResource::collection(
            $this->history->invoices($student, $this->perPage()),
        ));
    }

    /** GET /students/{student}/payments */
    public function payments(Student $student): JsonResponse
    {
        $this->authorize('viewPayments', $student);

        return $this->paginated(StudentPaymentResource::collection(
            $this->history->payments($student, $this->perPage()),
        ));
    }
}
