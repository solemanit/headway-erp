import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import type { DropdownItem } from '@/components/ui/types';
import vCan from '@/directives/can';
import { useAuthStore } from '@/stores/auth';
import type { AdminUser, Role, UserCan } from '@/types/admin';
import {
    assignableRoles,
    availableUserActions,
    normalizeRoleNames,
    sameRoles,
} from '../userActions';

const listUsersMock = vi.fn();

vi.mock('@/api/admin', () => ({
    listUsers: (...args: unknown[]) => listUsersMock(...args),
    fetchAllRoles: vi.fn(() => Promise.resolve([])),
    activateUser: vi.fn(),
    deactivateUser: vi.fn(),
    deleteUser: vi.fn(),
    createUser: vi.fn(),
    updateUser: vi.fn(),
    updateUserRoles: vi.fn(),
    resetUserPassword: vi.fn(),
}));

const NONE: UserCan = {
    edit: false,
    delete: false,
    manage: false,
    assign_roles: false,
};
const ALL: UserCan = {
    edit: true,
    delete: true,
    manage: true,
    assign_roles: true,
};

function user(
    id: number,
    can: UserCan | undefined,
    status: AdminUser['status'] = 'active',
): AdminUser {
    return {
        id,
        name: `User ${id}`,
        email: `user${id}@example.test`,
        phone: null,
        avatar_url: null,
        status,
        status_label: status === 'active' ? 'Active' : 'Inactive',
        roles: ['Accountant'],
        email_verified_at: null,
        last_login_at: null,
        last_login_ip: null,
        created_at: '2026-11-01T10:00:00+06:00',
        updated_at: null,
        deleted_at: null,
        can,
    };
}

function role(id: number, name: string, isSuperAdmin = false): Role {
    return {
        id,
        name,
        is_system: isSuperAdmin,
        is_super_admin: isSuperAdmin,
        created_at: null,
        updated_at: null,
    };
}

describe('availableUserActions', () => {
    it('offers nothing without can flags', () => {
        expect(availableUserActions(user(1, undefined))).toEqual([]);
        expect(availableUserActions(user(1, NONE))).toEqual([]);
    });

    it('offers every action allowed by the API, deactivate for active users', () => {
        expect(availableUserActions(user(1, ALL))).toEqual([
            'edit',
            'roles',
            'reset-password',
            'deactivate',
            'delete',
        ]);
    });

    it('offers activate instead of deactivate for inactive users', () => {
        expect(availableUserActions(user(1, ALL, 'inactive'))).toEqual([
            'edit',
            'roles',
            'reset-password',
            'activate',
            'delete',
        ]);
    });

    it('maps each flag to its own actions', () => {
        expect(availableUserActions(user(1, { ...NONE, edit: true }))).toEqual([
            'edit',
        ]);
        expect(
            availableUserActions(user(1, { ...NONE, assign_roles: true })),
        ).toEqual(['roles']);
        expect(
            availableUserActions(
                user(1, { ...NONE, manage: true }, 'inactive'),
            ),
        ).toEqual(['reset-password', 'activate']);
        expect(
            availableUserActions(user(1, { ...NONE, delete: true })),
        ).toEqual(['delete']);
    });

    it('hides status and delete actions on the signed-in user (API sends them false)', () => {
        const self = user(1, {
            edit: true,
            assign_roles: false,
            manage: false,
            delete: false,
        });
        expect(availableUserActions(self)).toEqual(['edit']);
    });
});

describe('role helpers', () => {
    const roles = [
        role(1, 'Super Admin', true),
        role(2, 'Admin'),
        role(3, 'Accountant'),
    ];

    it('shows the Super Admin role only to Super Admins', () => {
        expect(assignableRoles(roles, false).map((r) => r.name)).toEqual([
            'Admin',
            'Accountant',
        ]);
        expect(assignableRoles(roles, true)).toHaveLength(3);
    });

    it('compares role selections regardless of order and duplicates', () => {
        expect(normalizeRoleNames(['Trainer', 'Admin', 'Trainer'])).toEqual([
            'Admin',
            'Trainer',
        ]);
        expect(sameRoles(['Admin', 'Trainer'], ['Trainer', 'Admin'])).toBe(
            true,
        );
        expect(sameRoles(['Admin'], ['Admin', 'Trainer'])).toBe(false);
    });
});

describe('UsersPage row actions', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        listUsersMock.mockReset();
    });

    async function mountPage(rows: AdminUser[]) {
        listUsersMock.mockResolvedValue({
            success: true,
            message: null,
            data: rows,
            meta: {
                current_page: 1,
                per_page: 15,
                total: rows.length,
                last_page: 1,
                from: 1,
                to: rows.length,
            },
        });

        const auth = useAuthStore();
        auth.applySession({
            user: {
                id: 99,
                name: 'Admin',
                email: 'admin@example.test',
                phone: null,
                avatar_url: null,
                status: 'active',
            },
            roles: ['Admin'],
            permissions: ['users.view', 'users.create', 'users.edit'],
            isSuperAdmin: false,
        });

        const { default: UsersPage } =
            await import('@/pages/admin/users/UsersPage.vue');
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                {
                    path: '/admin/users',
                    name: 'admin.users.index',
                    component: UsersPage,
                    meta: { title: 'Users' },
                },
            ],
        });
        await router.push('/admin/users');
        await router.isReady();

        const wrapper = mount(
            defineComponent({ render: () => h(RouterView) }),
            {
                global: {
                    plugins: [router],
                    directives: { can: vCan },
                },
                attachTo: document.body,
            },
        );
        await flushPromises();

        return wrapper;
    }

    function labels(items: unknown): string[] {
        return (items as DropdownItem[]).map((item) => item.label);
    }

    it('renders each row’s menu from its own can flags', async () => {
        const wrapper = await mountPage([
            user(1, ALL),
            user(2, { ...NONE, edit: true }),
            user(3, { ...ALL, delete: false }, 'inactive'),
        ]);

        const menus = wrapper.findAllComponents(AppDropdown);
        expect(menus).toHaveLength(3);
        expect(labels(menus[0]?.props('items'))).toEqual([
            'Edit details',
            'Manage roles',
            'Reset password',
            'Deactivate',
            'Delete',
        ]);
        expect(labels(menus[1]?.props('items'))).toEqual(['Edit details']);
        expect(labels(menus[2]?.props('items'))).toEqual([
            'Edit details',
            'Manage roles',
            'Reset password',
            'Activate',
        ]);

        wrapper.unmount();
    });

    it('shows no menu for rows without any permitted action', async () => {
        const wrapper = await mountPage([user(4, NONE), user(5, undefined)]);

        expect(wrapper.text()).toContain('User 4');
        expect(wrapper.findAllComponents(AppDropdown)).toHaveLength(0);

        wrapper.unmount();
    });
});
