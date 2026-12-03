import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { ApiError } from '@/api/types';
import type { AuthSession } from '@/types/auth';
import { useAuthStore } from '../auth';

const fetchMeMock = vi.fn();
const loginMock = vi.fn();
const logoutMock = vi.fn();

vi.mock('@/api/auth', () => ({
    fetchMe: () => fetchMeMock(),
    login: (credentials: unknown) => loginMock(credentials),
    logout: () => logoutMock(),
}));

vi.mock('@/api/http', () => ({
    ensureCsrfCookie: vi.fn(() => Promise.resolve()),
}));

function session(overrides: Partial<AuthSession> = {}): AuthSession {
    return {
        user: {
            id: 1,
            name: 'Rahim Uddin',
            email: 'rahim@example.com',
            phone: null,
            avatar_url: null,
            status: 'active',
        },
        roles: ['Accountant'],
        permissions: ['invoices.view', 'payments.create'],
        isSuperAdmin: false,
        ...overrides,
    };
}

describe('auth store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        fetchMeMock.mockReset();
        loginMock.mockReset();
        logoutMock.mockReset();
    });

    it('denies everything while signed out', () => {
        const auth = useAuthStore();
        expect(auth.isAuthenticated).toBe(false);
        expect(auth.can('invoices.view')).toBe(false);
        expect(auth.canAll(['invoices.view'])).toBe(false);
    });

    it('checks a single permission and any-of lists', () => {
        const auth = useAuthStore();
        auth.applySession(session());

        expect(auth.can('invoices.view')).toBe(true);
        expect(auth.can('invoices.approve')).toBe(false);
        expect(auth.can(['invoices.approve', 'payments.create'])).toBe(true);
        expect(auth.can(['invoices.approve', 'expenses.approve'])).toBe(false);
    });

    it('treats empty permission input as allowed', () => {
        const auth = useAuthStore();
        auth.applySession(session());

        expect(auth.can(undefined)).toBe(true);
        expect(auth.can(null)).toBe(true);
        expect(auth.can([])).toBe(true);
        expect(auth.canAll([])).toBe(true);
    });

    it('requires every permission for canAll', () => {
        const auth = useAuthStore();
        auth.applySession(session());

        expect(auth.canAll(['invoices.view', 'payments.create'])).toBe(true);
        expect(auth.canAll(['invoices.view', 'invoices.approve'])).toBe(false);
    });

    it('grants everything to a Super Admin', () => {
        const auth = useAuthStore();
        auth.applySession(
            session({
                roles: ['Super Admin'],
                permissions: [],
                isSuperAdmin: false,
            }),
        );

        expect(auth.isSuperAdmin).toBe(true);
        expect(auth.can('settings.manage')).toBe(true);
        expect(auth.can(['roles.manage'])).toBe(true);
        expect(auth.canAll(['users.delete', 'accounting_periods.manage'])).toBe(
            true,
        );
    });

    it('loads the session once for concurrent fetchMe calls', async () => {
        fetchMeMock.mockResolvedValue(
            session({ permissions: ['dashboard.view'] }),
        );
        const auth = useAuthStore();

        const [first, second] = await Promise.all([
            auth.fetchMe(),
            auth.fetchMe(),
        ]);

        expect(fetchMeMock).toHaveBeenCalledTimes(1);
        expect(first?.email).toBe('rahim@example.com');
        expect(second?.email).toBe('rahim@example.com');
        expect(auth.hydrated).toBe(true);
        expect(auth.can('dashboard.view')).toBe(true);
    });

    it('clears the session when /auth/me returns 401', async () => {
        fetchMeMock.mockRejectedValue(
            new ApiError({ status: 401, message: 'Unauthenticated.' }),
        );
        const auth = useAuthStore();
        auth.applySession(session());

        const user = await auth.fetchMe();

        expect(user).toBeNull();
        expect(auth.isAuthenticated).toBe(false);
        expect(auth.hydrated).toBe(true);
        expect(auth.can('invoices.view')).toBe(false);
    });

    it('applies the session returned by login without another /me call', async () => {
        loginMock.mockResolvedValue({
            user: session().user,
            session: session(),
            token: null,
        });
        const auth = useAuthStore();

        await auth.login({ email: 'rahim@example.com', password: 'secret' });

        expect(loginMock).toHaveBeenCalledWith({
            email: 'rahim@example.com',
            password: 'secret',
        });
        expect(fetchMeMock).not.toHaveBeenCalled();
        expect(auth.isAuthenticated).toBe(true);
        expect(auth.roles).toEqual(['Accountant']);
    });

    it('clears local state on logout even if the API call fails', async () => {
        logoutMock.mockRejectedValue(
            new ApiError({ status: 401, message: 'Unauthenticated.' }),
        );
        const auth = useAuthStore();
        auth.applySession(session());

        await auth.logout();

        expect(auth.isAuthenticated).toBe(false);
        expect(auth.permissions.size).toBe(0);
    });
});
