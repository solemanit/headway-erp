<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

/**
 * batches.* permissions. Super Admins bypass this policy via Gate::before.
 */
class BatchPolicy
{
    /** Screens that need the batch select box (batches, enrollment forms, attendance). */
    private const array OPTION_PERMISSIONS = [
        'batches.view', 'enrollments.create', 'enrollments.edit', 'attendance.view',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('batches.view');
    }

    public function view(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    /**
     * List every open batch in the select box. Users who reach the options only
     * through attendance.view see the batches they teach.
     */
    public function browseOptions(User $user): bool
    {
        return $user->hasAnyPermission(['batches.view', 'enrollments.create', 'enrollments.edit']);
    }

    /** Every batch, not only those taught by the user's linked employee (attendance scoping). */
    public function accessAll(User $user): bool
    {
        return $user->checkPermissionTo('batches.edit');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('batches.create');
    }

    public function update(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.edit');
    }

    public function changeStatus(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.edit');
    }

    /** List the students of a batch. */
    public function viewStudents(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.view');
    }

    /** Assign / unassign enrollments. */
    public function manageStudents(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.edit');
    }

    public function delete(User $user, Batch $batch): bool
    {
        return $user->checkPermissionTo('batches.delete');
    }
}
