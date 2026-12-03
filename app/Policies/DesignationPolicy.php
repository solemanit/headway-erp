<?php

namespace App\Policies;

use App\Models\Designation;
use App\Models\User;

/**
 * designations.* permissions. Super Admins bypass this policy via Gate::before.
 */
class DesignationPolicy
{
    /** Screens that need the designations select box (employee forms and filters). */
    private const array OPTION_PERMISSIONS = [
        'designations.view', 'employees.view', 'employees.create', 'employees.edit',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('designations.view');
    }

    public function view(User $user, Designation $designation): bool
    {
        return $user->checkPermissionTo('designations.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('designations.create');
    }

    public function update(User $user, Designation $designation): bool
    {
        return $user->checkPermissionTo('designations.edit');
    }

    public function delete(User $user, Designation $designation): bool
    {
        return $user->checkPermissionTo('designations.delete');
    }
}
