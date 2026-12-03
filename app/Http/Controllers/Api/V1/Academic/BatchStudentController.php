<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\BatchAssignStudentsRequest;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Services\Academic\BatchService;
use Illuminate\Http\JsonResponse;

/**
 * Students of a batch = its active enrollments. Enrollments are created by the
 * Enrollment module; here they are only assigned to / removed from batches.
 */
class BatchStudentController extends ApiController
{
    public function __construct(private readonly BatchService $batches) {}

    /**
     * GET /batches/{batch}/students → active enrollments with student code/name/phone,
     * enrollment_no and attendance totals/percentage in this batch.
     */
    public function index(Batch $batch): JsonResponse
    {
        $this->authorize('viewStudents', $batch);

        return $this->success($this->batches->students($batch), null, 200, $this->seats($batch));
    }

    /** POST /batches/{batch}/students {enrollment_ids: []} */
    public function store(BatchAssignStudentsRequest $request, Batch $batch): JsonResponse
    {
        $this->authorize('manageStudents', $batch);

        $result = $this->batches->assignStudents($batch, $request->enrollmentIds());

        $message = $result['assigned'] === 0
            ? 'The selected enrollments are already assigned to this batch.'
            : $result['assigned'].' '.($result['assigned'] === 1 ? 'student' : 'students').' assigned to the batch.';

        return $this->success($this->batches->students($batch), $message, 200, [...$this->seats($batch), ...$result]);
    }

    /** DELETE /batches/{batch}/students/{enrollment} */
    public function destroy(Batch $batch, Enrollment $enrollment): JsonResponse
    {
        $this->authorize('manageStudents', $batch);

        $this->batches->unassignStudent($batch, $enrollment);

        return $this->message('Student removed from the batch.');
    }

    /** @return array{capacity: int, active_enrollments_count: int, available_seats: int} */
    private function seats(Batch $batch): array
    {
        $batch->loadCount('activeEnrollments');

        return [
            'capacity' => $batch->capacity,
            'active_enrollments_count' => $batch->occupiedSeats(),
            'available_seats' => $batch->availableSeats(),
        ];
    }
}
