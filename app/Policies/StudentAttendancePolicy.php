<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;
use App\Services\Attendance\AttendanceLock;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\Response;

/**
 * Student attendance (attendance.* permissions). Super Admins bypass this
 * policy via Gate::before.
 *
 * Instructor scoping: a user without batches.edit may only view, record and
 * export the attendance of batches whose instructor is the employee linked to
 * their login (employees.user_id).
 */
class StudentAttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('attendance.view');
    }

    public function viewBatch(User $user, Batch $batch): Response
    {
        if (! $user->checkPermissionTo('attendance.view')) {
            return Response::deny();
        }

        return $this->coversBatch($user, $batch);
    }

    /** Record (create) attendance of the batch on the given date. */
    public function record(User $user, Batch $batch, CarbonInterface $date): Response
    {
        if (! $user->checkPermissionTo('attendance.create')) {
            return Response::deny();
        }

        $scope = $this->coversBatch($user, $batch);
        if ($scope->denied()) {
            return $scope;
        }

        if (AttendanceLock::isLocked($date) && ! $user->checkPermissionTo('attendance.manage')) {
            return Response::deny('Attendance older than '.AttendanceLock::EDITABLE_DAYS.' days is locked. Only users with the attendance manage permission can change it.');
        }

        return Response::allow();
    }

    /** Change attendance that has already been recorded. */
    public function update(User $user): Response
    {
        return $user->checkPermissionTo('attendance.edit')
            ? Response::allow()
            : Response::deny('You do not have permission to change attendance that has already been recorded.');
    }

    /** Edit locked (older than 7 days) attendance. */
    public function manage(User $user): bool
    {
        return $user->checkPermissionTo('attendance.manage');
    }

    public function export(User $user, Batch $batch): Response
    {
        if (! $user->checkPermissionTo('attendance.export')) {
            return Response::deny();
        }

        return $this->coversBatch($user, $batch);
    }

    /** Whether the user may work with every batch (no instructor scoping). */
    public function accessAllBatches(User $user): bool
    {
        return $user->checkPermissionTo('batches.edit');
    }

    private function coversBatch(User $user, Batch $batch): Response
    {
        if ($this->accessAllBatches($user)) {
            return Response::allow();
        }

        $employeeId = $user->employee?->getKey();
        if ($employeeId !== null && $batch->instructor_id !== null && (int) $batch->instructor_id === (int) $employeeId) {
            return Response::allow();
        }

        return Response::deny('You can only access the attendance of batches you teach.');
    }
}
