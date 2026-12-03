<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * employees.* permissions. Super Admins bypass this policy via Gate::before.
 *
 * Salary, bank details and the national ID are only exposed to, and can only
 * be set by, users holding employees.edit (viewSensitive / setSensitive).
 */
class EmployeePolicy
{
    /** Screens that need the employee select box (instructor/coordinator pickers, expenses). */
    private const array OPTION_PERMISSIONS = [
        'employees.view', 'batches.create', 'batches.edit', 'courses.create', 'courses.edit',
        'expenses.create', 'expenses.edit',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('employees.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->checkPermissionTo('employees.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('employees.create');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->checkPermissionTo('employees.edit');
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->checkPermissionTo('employees.delete');
    }

    public function export(User $user): bool
    {
        return $user->checkPermissionTo('employees.export');
    }

    /** Salary, bank details and national ID. */
    public function viewSensitive(User $user): bool
    {
        return $user->checkPermissionTo('employees.edit');
    }

    /**
     * Supply salary, bank details or the national ID when creating an employee
     * (updating an employee already requires employees.edit).
     */
    public function setSensitive(User $user): Response
    {
        return $user->checkPermissionTo('employees.edit')
            ? Response::allow()
            : Response::deny('You do not have permission to set salary, bank or national ID details.');
    }

    /** Assign the employee as default instructor of courses (PUT employees/{employee}/courses). */
    public function assignCourses(User $user, Employee $employee): bool
    {
        return $user->checkPermissionTo('employees.edit') && $user->checkPermissionTo('courses.edit');
    }
}
