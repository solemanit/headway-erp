<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Spatie\Permission\Models\Role;

/**
 * Authorization for user administration. Super Admins bypass this policy via
 * Gate::before. For everyone else:
 *  - the matching users.* permission is required;
 *  - Super Admin accounts can only be managed by a Super Admin;
 *  - no privilege escalation: you cannot manage a user, or assign a role,
 *    that holds permissions you do not hold yourself.
 * Self-protection rules (cannot deactivate/delete/demote yourself) are
 * enforced by App\Services\Admin\UserService for every actor.
 */
class UserPolicy
{
    /** Permissions that may load the users select box (e.g. linking an employee to a login). */
    private const array OPTION_PERMISSIONS = ['users.view', 'employees.create', 'employees.edit', 'audit_logs.view'];

    public function viewAny(User $actor): bool
    {
        return $actor->checkPermissionTo('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->checkPermissionTo('users.view');
    }

    public function options(User $actor): bool
    {
        return $actor->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $actor): bool
    {
        return $actor->checkPermissionTo('users.create');
    }

    public function update(User $actor, User $user): Response
    {
        return $this->manageTarget($actor, $user, 'users.edit');
    }

    public function delete(User $actor, User $user): Response
    {
        return $this->manageTarget($actor, $user, 'users.delete');
    }

    /** Activate, deactivate and reset another user's password. */
    public function manage(User $actor, User $user): Response
    {
        return $this->manageTarget($actor, $user, 'users.manage');
    }

    /**
     * Assign roles to a new user ($user = null) or replace an existing user's roles.
     *
     * @param  array<int, string>  $roles  role names
     */
    public function assignRoles(User $actor, array $roles, ?User $user = null): Response
    {
        $response = $user === null
            ? ($actor->checkPermissionTo('users.manage') ? Response::allow() : Response::deny())
            : $this->manageTarget($actor, $user, 'users.manage');

        if ($response->denied()) {
            return $response;
        }

        if (in_array(User::SUPER_ADMIN_ROLE, $roles, true) && ! $actor->isSuperAdmin()) {
            return Response::deny('Only a Super Admin can assign the Super Admin role.');
        }

        $granted = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roles)
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'));

        if (! $actor->holdsAllPermissions($granted)) {
            return Response::deny('You cannot assign a role that grants permissions you do not have.');
        }

        return Response::allow();
    }

    private function manageTarget(User $actor, User $user, string $permission): Response
    {
        if (! $actor->checkPermissionTo($permission)) {
            return Response::deny();
        }

        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return Response::deny('Only a Super Admin can manage a Super Admin account.');
        }

        if (! $actor->holdsAllPermissions($user->effectivePermissionNames())) {
            return Response::deny('You cannot manage a user who has permissions you do not have.');
        }

        return Response::allow();
    }
}
