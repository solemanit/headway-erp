<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

/**
 * departments.* permissions. Super Admins bypass this policy via Gate::before.
 */
class DepartmentPolicy
{
    /** Screens that need the departments select box (employee forms/filters, designations, staff attendance). */
    private const array OPTION_PERMISSIONS = [
        'departments.view', 'designations.view', 'designations.create', 'designations.edit',
        'employees.view', 'employees.create', 'employees.edit', 'attendance.view',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('departments.view');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->checkPermissionTo('departments.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('departments.create');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->checkPermissionTo('departments.edit');
    }

    public function delete(User $user, Department $department): bool
    {
        return $user->checkPermissionTo('departments.delete');
    }
}
