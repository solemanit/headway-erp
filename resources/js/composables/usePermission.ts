import { storeToRefs } from 'pinia';
import type { Ref } from 'vue';
import { useAuthStore, type PermissionInput } from '@/stores/auth';

export interface UsePermission {
    /** Any-of check (Super Admin always true). */
    can: (permission: PermissionInput) => boolean;
    /** All-of check. */
    canAll: (permissions: readonly string[]) => boolean;
    hasRole: (role: string | readonly string[]) => boolean;
    isSuperAdmin: Ref<boolean>;
}

export function usePermission(): UsePermission {
    const auth = useAuthStore();
    const { isSuperAdmin } = storeToRefs(auth);

    return {
        can: (permission) => auth.can(permission),
        canAll: (permissions) => auth.canAll(permissions),
        hasRole: (role) => auth.hasRole(role),
        isSuperAdmin,
    };
}
