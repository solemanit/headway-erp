import type { AdminUser, Role } from '@/types/admin';

export const SUPER_ADMIN_ROLE = 'Super Admin';

export type UserActionKey =
    | 'edit'
    | 'roles'
    | 'reset-password'
    | 'activate'
    | 'deactivate'
    | 'delete';

/**
 * Row actions the signed-in user may run on `user`, driven by the API's `can`
 * hints (UserResource), which already apply Super Admin protection, privilege
 * escalation and self-action rules. The backend enforces them again.
 *
 * - edit → can.edit
 * - roles → can.assign_roles
 * - reset-password, activate/deactivate (by current status) → can.manage
 * - delete → can.delete
 */
export function availableUserActions(
    user: Pick<AdminUser, 'status' | 'can'>,
): UserActionKey[] {
    const can = user.can;
    if (!can) {
        return [];
    }
    const actions: UserActionKey[] = [];
    if (can.edit) {
        actions.push('edit');
    }
    if (can.assign_roles) {
        actions.push('roles');
    }
    if (can.manage) {
        actions.push('reset-password');
        actions.push(user.status === 'active' ? 'deactivate' : 'activate');
    }
    if (can.delete) {
        actions.push('delete');
    }

    return actions;
}

/**
 * Roles offered in role pickers: the Super Admin role is only shown to Super
 * Admins (only they may assign it — UserPolicy::assignRoles).
 */
export function assignableRoles(
    roles: readonly Role[],
    actorIsSuperAdmin: boolean,
): Role[] {
    return roles.filter(
        (role) =>
            actorIsSuperAdmin ||
            (!role.is_super_admin && role.name !== SUPER_ADMIN_ROLE),
    );
}

/** Sorted, de-duplicated role names (the API compares sorted lists). */
export function normalizeRoleNames(roles: readonly string[]): string[] {
    return [...new Set(roles)].sort((a, b) => a.localeCompare(b));
}

export function sameRoles(a: readonly string[], b: readonly string[]): boolean {
    const left = normalizeRoleNames(a);
    const right = normalizeRoleNames(b);

    return (
        left.length === right.length &&
        left.every((role, index) => role === right[index])
    );
}
