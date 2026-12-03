import type { RouteRecordRaw } from 'vue-router';

const ADMINISTRATION = { label: 'Administration' };

/** Administration routes (ARCHITECTURE §12.3): users, roles, audit trail, settings. */
const routes: RouteRecordRaw[] = [
    {
        path: '/admin/users',
        name: 'admin.users.index',
        component: () => import('@/pages/admin/users/UsersPage.vue'),
        meta: {
            title: 'Users',
            permission: 'users.view',
            breadcrumb: [ADMINISTRATION, { label: 'Users' }],
        },
    },
    {
        path: '/admin/roles',
        name: 'admin.roles.index',
        component: () => import('@/pages/admin/roles/RolesPage.vue'),
        meta: {
            title: 'Roles & Permissions',
            permission: 'roles.view',
            breadcrumb: [ADMINISTRATION, { label: 'Roles & Permissions' }],
        },
    },
    {
        path: '/admin/roles/:id(\\d+)',
        name: 'admin.roles.show',
        component: () => import('@/pages/admin/roles/RoleShowPage.vue'),
        meta: {
            title: 'Role permissions',
            permission: 'roles.view',
            breadcrumb: [
                ADMINISTRATION,
                { label: 'Roles & Permissions', to: '/admin/roles' },
                { label: 'Role permissions' },
            ],
        },
    },
    {
        path: '/admin/audit-logs',
        name: 'admin.audit-logs.index',
        component: () => import('@/pages/admin/audit/AuditLogsPage.vue'),
        meta: {
            title: 'Audit Logs',
            permission: 'audit_logs.view',
            breadcrumb: [ADMINISTRATION, { label: 'Audit Logs' }],
        },
    },
    {
        path: '/admin/login-activity',
        name: 'admin.login-activity.index',
        component: () => import('@/pages/admin/audit/LoginActivityPage.vue'),
        meta: {
            title: 'Login Activity',
            permission: 'audit_logs.view',
            breadcrumb: [ADMINISTRATION, { label: 'Login Activity' }],
        },
    },
    {
        path: '/settings',
        name: 'settings',
        component: () => import('@/pages/settings/SettingsPage.vue'),
        meta: {
            title: 'Settings',
            permission: 'settings.view',
            breadcrumb: [ADMINISTRATION, { label: 'Settings' }],
        },
    },
];

export default routes;
