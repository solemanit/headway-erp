<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Spatie\Permission\Models\Role;

/**
 * Authorization for roles and the permission matrix (registered for
 * Spatie\Permission\Models\Role in AppServiceProvider). Super Admins bypass
 * it via Gate::before; system-role and Super Admin role protections are
 * enforced by App\Services\Admin\RoleService for every actor.
 */
class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->checkPermissionTo('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->checkPermissionTo('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->checkPermissionTo('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->checkPermissionTo('roles.edit');
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->checkPermissionTo('roles.delete');
    }

    /**
     * Edit the role's permission matrix. You cannot change a role that holds,
     * or would be granted, permissions you do not hold yourself.
     *
     * @param  array<int, string>  $permissions  the requested permission names
     */
    public function updatePermissions(User $actor, Role $role, array $permissions = []): Response
    {
        if (! $actor->checkPermissionTo('roles.manage')) {
            return Response::deny();
        }

        $involved = $role->permissions()->pluck('name')->merge($permissions);

        if (! $actor->holdsAllPermissions($involved)) {
            return Response::deny('You cannot change a role that has, or would be granted, permissions you do not have.');
        }

        return Response::allow();
    }
}
