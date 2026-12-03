import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { defineComponent } from 'vue';
import {
    createMemoryHistory,
    createRouter,
    type RouteRecordRaw,
} from 'vue-router';
import { ApiError } from '@/api/types';
import { useAuthStore } from '@/stores/auth';
import type { AuthSession } from '@/types/auth';
import { installGuards, safeRedirect } from '../guards';

const fetchMeMock = vi.fn();

vi.mock('@/api/auth', () => ({
    fetchMe: () => fetchMeMock(),
    login: vi.fn(),
    logout: vi.fn(),
}));

vi.mock('@/api/settings', () => ({
    fetchPublicSettings: vi.fn(() => Promise.reject(new Error('offline'))),
}));

const Page = defineComponent({ render: () => null });

const routes: RouteRecordRaw[] = [
    {
        path: '/',
        name: 'dashboard',
        component: Page,
        meta: { title: 'Dashboard', permission: 'dashboard.view' },
    },
    {
        path: '/login',
        name: 'login',
        component: Page,
        meta: { title: 'Sign in', guest: true, layout: 'auth' },
    },
    {
        path: '/invoices',
        name: 'invoices.index',
        component: Page,
        meta: { title: 'Invoices', permission: 'invoices.view' },
    },
    {
        path: '/payments',
        name: 'payments.index',
        component: Page,
        meta: {
            title: 'Payments',
            permission: ['payments.view', 'payments.create'],
        },
    },
    {
        path: '/profile',
        name: 'profile',
        component: Page,
        meta: { title: 'My profile' },
    },
    {
        path: '/403',
        name: 'forbidden',
        component: Page,
        meta: { title: 'Access denied' },
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: Page,
        meta: { title: 'Page not found', public: true },
    },
];

function makeRouter() {
    const router = createRouter({ history: createMemoryHistory(), routes });
    installGuards(router);
    return router;
}

function session(
    permissions: string[],
    roles: string[] = ['Accountant'],
): AuthSession {
    return {
        user: {
            id: 1,
            name: 'Rahim',
            email: 'rahim@example.com',
            phone: null,
            avatar_url: null,
            status: 'active',
        },
        roles,
        permissions,
        isSuperAdmin: roles.includes('Super Admin'),
    };
}

describe('router guards', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        fetchMeMock.mockReset();
        document.title = '';
    });

    it('resolves the session once before the first navigation', async () => {
        fetchMeMock.mockResolvedValue(
            session(['dashboard.view', 'invoices.view']),
        );
        const router = makeRouter();

        await router.push('/invoices');
        await router.push('/');

        expect(fetchMeMock).toHaveBeenCalledTimes(1);
        expect(router.currentRoute.value.name).toBe('dashboard');
    });

    it('redirects guests to /login with the requested path', async () => {
        fetchMeMock.mockRejectedValue(
            new ApiError({ status: 401, message: 'Unauthenticated.' }),
        );
        const router = makeRouter();

        await router.push('/invoices?filter[status]=unpaid');

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe(
            '/invoices?filter[status]=unpaid',
        );
    });

    it('sends users without the permission to /403', async () => {
        const router = makeRouter();
        const auth = useAuthStore();
        auth.applySession(session(['dashboard.view']));
        auth.hydrated = true;

        await router.push('/invoices');

        expect(router.currentRoute.value.name).toBe('forbidden');
        expect(router.currentRoute.value.query.from).toBe('/invoices');
    });

    it('accepts any of several permissions', async () => {
        const router = makeRouter();
        const auth = useAuthStore();
        auth.applySession(session(['payments.create']));
        auth.hydrated = true;

        await router.push('/payments');

        expect(router.currentRoute.value.name).toBe('payments.index');
    });

    it('lets a Super Admin through every permission check', async () => {
        const router = makeRouter();
        const auth = useAuthStore();
        auth.applySession(session([], ['Super Admin']));
        auth.hydrated = true;

        await router.push('/invoices');

        expect(router.currentRoute.value.name).toBe('invoices.index');
    });

    it('keeps signed-in users away from guest pages and honours ?redirect', async () => {
        const router = makeRouter();
        const auth = useAuthStore();
        auth.applySession(session(['dashboard.view', 'invoices.view']));
        auth.hydrated = true;

        await router.push('/login');
        expect(router.currentRoute.value.name).toBe('dashboard');

        await router.push('/login?redirect=/invoices');
        expect(router.currentRoute.value.path).toBe('/invoices');
    });

    it('allows public pages for guests and sets the document title', async () => {
        fetchMeMock.mockRejectedValue(
            new ApiError({ status: 401, message: 'Unauthenticated.' }),
        );
        const router = makeRouter();

        await router.push('/no/such/page');

        expect(router.currentRoute.value.name).toBe('not-found');
        expect(document.title).toBe('Page not found · Headway IT');
    });

    it('only accepts same-app redirect targets', () => {
        expect(safeRedirect('/courses?page=2')).toBe('/courses?page=2');
        expect(safeRedirect('//evil.example')).toBeNull();
        expect(safeRedirect('https://evil.example')).toBeNull();
        expect(safeRedirect('/login')).toBeNull();
        expect(safeRedirect(['/students'])).toBe('/students');
        expect(safeRedirect(undefined)).toBeNull();
    });
});
