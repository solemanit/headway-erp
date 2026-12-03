<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Attendance\AttendanceLock;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\Response;

/**
 * Staff attendance (attendance.* permissions). Super Admins bypass this
 * policy via Gate::before.
 *
 * Seeing (and recording) the attendance of all staff additionally requires
 * employees.view. Users with attendance.view only (e.g. the Employee and
 * Instructor roles) see their own attendance: the employee linked to their
 * login.
 */
class EmployeeAttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('attendance.view');
    }

    /** See every employee's attendance (otherwise only the user's own). */
    public function viewAll(User $user): bool
    {
        return $user->checkPermissionTo('attendance.view') && $user->checkPermissionTo('employees.view');
    }

    /** Record (create) staff attendance on the given date. */
    public function record(User $user, CarbonInterface $date): Response
    {
        if (! $user->checkPermissionTo('attendance.create') || ! $user->checkPermissionTo('employees.view')) {
            return Response::deny();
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

    public function manage(User $user): bool
    {
        return $user->checkPermissionTo('attendance.manage');
    }

    public function export(User $user): bool
    {
        return $user->checkPermissionTo('attendance.export');
    }
}
