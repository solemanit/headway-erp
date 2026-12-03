import { defineStore } from 'pinia';
import { computed, ref, shallowRef } from 'vue';
import * as authApi from '@/api/auth';
import { ensureCsrfCookie } from '@/api/http';
import { isApiError } from '@/api/types';
import type { AuthSession, AuthUser, LoginCredentials } from '@/types/auth';

export const SUPER_ADMIN_ROLE = 'Super Admin';

/** A permission name, or a list meaning "any of these". */
export type PermissionInput = string | readonly string[] | null | undefined;

export const useAuthStore = defineStore('auth', () => {
    const user = ref<AuthUser | null>(null);
    const roles = ref<string[]>([]);
    const permissions = shallowRef<Set<string>>(new Set());
    const isSuperAdmin = ref(false);
    /** True once the session has been resolved (signed in or not). */
    const hydrated = ref(false);

    const isAuthenticated = computed(() => user.value !== null);

    let pendingFetch: Promise<AuthUser | null> | null = null;

    function applySession(session: AuthSession): void {
        user.value = session.user;
        roles.value = [...session.roles];
        permissions.value = new Set(session.permissions);
        isSuperAdmin.value =
            session.isSuperAdmin || session.roles.includes(SUPER_ADMIN_ROLE);
    }

    /** Forget the current user locally (no API call). */
    function clear(): void {
        user.value = null;
        roles.value = [];
        permissions.value = new Set();
        isSuperAdmin.value = false;
        hydrated.value = true;
    }

    /** Any-of permission check. Super Admins pass everything; empty input passes. */
    function can(permission: PermissionInput): boolean {
        if (permission === null || permission === undefined) {
            return true;
        }
        const list = typeof permission === 'string' ? [permission] : permission;
        if (list.length === 0) {
            return true;
        }
        if (!isAuthenticated.value) {
            return false;
        }
        if (isSuperAdmin.value) {
            return true;
        }

        return list.some((name) => permissions.value.has(name));
    }

    /** All-of permission check. */
    function canAll(list: readonly string[]): boolean {
        if (list.length === 0) {
            return true;
        }
        if (!isAuthenticated.value) {
            return false;
        }
        if (isSuperAdmin.value) {
            return true;
        }

        return list.every((name) => permissions.value.has(name));
    }

    function hasRole(role: string | readonly string[]): boolean {
        const list = typeof role === 'string' ? [role] : role;

        return list.some((name) => roles.value.includes(name));
    }

    /**
     * Load the current session from GET /auth/me. Concurrent calls share one
     * request. Resolves null when not signed in.
     */
    function fetchMe(): Promise<AuthUser | null> {
        if (!pendingFetch) {
            pendingFetch = authApi
                .fetchMe()
                .then((session) => {
                    if (session) {
                        applySession(session);
                    } else {
                        clear();
                    }
                    return user.value;
                })
                .catch((error: unknown) => {
                    if (
                        isApiError(error) &&
                        (error.status === 401 || error.status === 403)
                    ) {
                        clear();
                        return null;
                    }
                    // Network/server failure: keep any existing session, mark resolved.
                    hydrated.value = true;
                    throw error;
                })
                .finally(() => {
                    hydrated.value = true;
                    pendingFetch = null;
                });
        }

        return pendingFetch;
    }

    /** Sign in with the session cookie (CSRF bootstrap first), then load permissions. */
    async function login(
        credentials: LoginCredentials,
    ): Promise<AuthUser | null> {
        await ensureCsrfCookie();
        const result = await authApi.login(credentials);
        if (result.session) {
            applySession(result.session);
            hydrated.value = true;
            return user.value;
        }

        return fetchMe();
    }

    /** Sign out on the server (best effort) and clear local state. */
    async function logout(): Promise<void> {
        try {
            await authApi.logout();
        } catch {
            // The session may already be gone; local state is cleared regardless.
        } finally {
            clear();
        }
    }

    /** Replace the user object after a profile/avatar update. */
    function setUser(next: AuthUser): void {
        user.value = { ...user.value, ...next };
    }

    return {
        user,
        roles,
        permissions,
        isSuperAdmin,
        hydrated,
        isAuthenticated,
        can,
        canAll,
        hasRole,
        fetchMe,
        login,
        logout,
        clear,
        setUser,
        applySession,
    };
});
