import type { RouteRecordRaw } from 'vue-router';

const STUDENTS = { label: 'Students', to: '/students' };

/** Students routes (ARCHITECTURE §12.3): register, profiles, edit. */
const routes: RouteRecordRaw[] = [
    {
        path: '/students',
        name: 'students.index',
        component: () => import('@/pages/students/StudentsPage.vue'),
        meta: {
            title: 'Students',
            permission: 'students.view',
            breadcrumb: [{ label: 'Students' }],
        },
    },
    {
        path: '/students/create',
        name: 'students.create',
        component: () => import('@/pages/students/StudentCreatePage.vue'),
        meta: {
            title: 'Register Student',
            permission: 'students.create',
            breadcrumb: [STUDENTS, { label: 'Register Student' }],
        },
    },
    {
        path: '/students/:id(\\d+)',
        name: 'students.show',
        component: () => import('@/pages/students/StudentShowPage.vue'),
        meta: {
            title: 'Student Profile',
            permission: 'students.view',
            breadcrumb: [STUDENTS, { label: 'Student Profile' }],
        },
    },
    {
        path: '/students/:id(\\d+)/edit',
        name: 'students.edit',
        component: () => import('@/pages/students/StudentEditPage.vue'),
        meta: {
            title: 'Edit Student',
            permission: 'students.edit',
            breadcrumb: [STUDENTS, { label: 'Edit Student' }],
        },
    },
];

export default routes;
