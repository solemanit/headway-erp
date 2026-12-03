import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { vCan } from '@/directives/can';
import { useAuthStore } from '@/stores/auth';
import type { StudentAbilities, StudentProfile } from '@/types/students';
import StudentShowPage from '../StudentShowPage.vue';

const api = vi.hoisted(() => {
    const emptyPage = () =>
        Promise.resolve({
            success: true,
            message: null,
            data: [],
            meta: {
                current_page: 1,
                per_page: 10,
                total: 0,
                last_page: 1,
                from: null,
                to: null,
            },
        });
    return {
        getStudent: vi.fn(),
        listStudentEnrollments: vi.fn(emptyPage),
        listStudentInvoices: vi.fn(emptyPage),
        listStudentPayments: vi.fn(emptyPage),
        deleteStudent: vi.fn(),
        changeStudentStatus: vi.fn(),
        uploadStudentPhoto: vi.fn(),
        openRegistrationForm: vi.fn(),
        downloadRegistrationForm: vi.fn(),
        printRegistrationForm: vi.fn(),
    };
});

const toast = vi.hoisted(() => ({
    success: vi.fn(),
    error: vi.fn(),
    warning: vi.fn(),
    info: vi.fn(),
}));

vi.mock('@/api/students', () => api);
vi.mock('@/composables/useToast', () => ({
    toastApi: toast,
    useToast: () => toast,
}));

function abilities(overrides: Partial<StudentAbilities>): StudentAbilities {
    return {
        edit: false,
        change_status: false,
        delete: false,
        print: false,
        view_enrollments: false,
        view_invoices: false,
        view_payments: false,
        enroll: false,
        ...overrides,
    };
}

function profile(can: StudentAbilities): StudentProfile {
    return {
        id: 7,
        student_code: 'HIT-2026-00007',
        name: 'Rahim Uddin',
        father_name: 'Abdul Karim',
        mother_name: 'Rokeya Begum',
        phone: '01711-223344',
        alt_phone: null,
        email: 'rahim@example.com',
        gender: 'male',
        gender_label: 'Male',
        date_of_birth: '2002-05-14',
        age: 24,
        present_address: 'Dhanmondi, Dhaka',
        permanent_address: 'Mymensingh',
        emergency_contact_name: 'Abdul Karim',
        emergency_contact_phone: '01911-223344',
        emergency_contact_relation: 'Father',
        registration_date: '2026-02-10',
        status: 'active',
        status_label: 'Active',
        notes: null,
        photo_url: null,
        created_at: '2026-02-10T10:00:00+06:00',
        updated_at: '2026-02-11T10:00:00+06:00',
        summary: {
            enrollments_count: 4,
            active_enrollments_count: 2,
            total_billed: '20500.75',
            total_paid: '12000.25',
            total_due: '8500.50',
        },
        created_by: { id: 1, name: 'Admission Desk' },
        updated_by: null,
        can,
    };
}

const Stub = defineComponent({ render: () => h('div') });

async function mountPage(can: StudentAbilities, permissions: string[]) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const auth = useAuthStore();
    auth.applySession({
        user: {
            id: 1,
            name: 'Staff',
            email: 'staff@example.com',
            phone: null,
            avatar_url: null,
            status: 'active',
        },
        roles: ['Staff'],
        permissions,
        isSuperAdmin: false,
    });
    api.getStudent.mockResolvedValue({
        success: true,
        message: null,
        data: profile(can),
    });

    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/students', name: 'students.index', component: Stub },
            {
                path: '/students/:id(\\d+)',
                name: 'students.show',
                component: StudentShowPage,
            },
            {
                path: '/students/:id(\\d+)/edit',
                name: 'students.edit',
                component: Stub,
            },
            { path: '/:pathMatch(.*)*', component: Stub },
        ],
    });
    await router.push('/students/7');
    await router.isReady();

    const wrapper = mount(defineComponent({ render: () => h(RouterView) }), {
        attachTo: document.body,
        global: {
            plugins: [router, pinia],
            directives: { can: vCan },
            mocks: { $can: (permission: string) => auth.can(permission) },
        },
    });
    await flushPromises();

    return { wrapper, router };
}

function tabLabels(wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper']) {
    return wrapper
        .findAll('[role="tab"]')
        .map((tab) => tab.text().replace(/\d+$/, '').trim());
}

function buttonLabels(
    wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper'],
): string[] {
    return wrapper
        .findAll('a, button')
        .map((element) => element.text().trim())
        .filter((text) => text !== '');
}

describe('StudentShowPage', () => {
    beforeEach(() => {
        api.getStudent.mockReset();
        document.body.innerHTML = '';
    });

    it('shows every tab and action for an admission officer', async () => {
        const { wrapper } = await mountPage(
            abilities({
                edit: true,
                change_status: true,
                print: true,
                view_enrollments: true,
                view_invoices: true,
                view_payments: true,
                enroll: true,
            }),
            [
                'students.view',
                'students.create',
                'students.edit',
                'students.print',
                'enrollments.view',
                'enrollments.create',
                'invoices.view',
                'payments.view',
            ],
        );

        expect(api.getStudent).toHaveBeenCalledWith(7);
        expect(wrapper.text()).toContain('Rahim Uddin');
        expect(wrapper.text()).toContain('HIT-2026-00007');
        expect(tabLabels(wrapper)).toEqual([
            'Profile',
            'Enrollments',
            'Invoices',
            'Payments',
        ]);

        const buttons = buttonLabels(wrapper);
        expect(buttons).toContain('Enroll in course');
        expect(buttons).toContain('Edit');
        expect(buttons).toContain('Change status');
        expect(buttons).toContain('Registration form');
        // Students with enrollments are never deleted.
        expect(buttons).not.toContain('Delete');

        // Summary cards (money from the API, formatted for display).
        expect(wrapper.text()).toContain('20,500.75');
        expect(wrapper.text()).toContain('12,000.25');
        expect(wrapper.text()).toContain('8,500.50');
        expect(wrapper.text()).toContain('2 active enrollments');
        wrapper.unmount();
    });

    it('limits an instructor to the profile and enrollment history', async () => {
        const { wrapper } = await mountPage(
            abilities({ view_enrollments: true }),
            ['students.view', 'enrollments.view'],
        );

        expect(tabLabels(wrapper)).toEqual(['Profile', 'Enrollments']);

        const buttons = buttonLabels(wrapper);
        expect(buttons).not.toContain('Enroll in course');
        expect(buttons).not.toContain('Edit');
        expect(buttons).not.toContain('Change status');
        expect(buttons).not.toContain('Registration form');
        expect(buttons).not.toContain('Delete');
        wrapper.unmount();
    });

    it('offers Delete only when the API allows it', async () => {
        const { wrapper } = await mountPage(
            abilities({ edit: true, change_status: true, delete: true }),
            ['students.view', 'students.edit', 'students.delete'],
        );

        expect(buttonLabels(wrapper)).toContain('Delete');
        expect(tabLabels(wrapper)).toEqual(['Profile']);
        wrapper.unmount();
    });

    it('shows a not-found state for a missing student', async () => {
        const { ApiError } = await import('@/api/types');
        const pinia = createPinia();
        setActivePinia(pinia);
        api.getStudent.mockRejectedValue(
            new ApiError({ status: 404, message: 'Resource not found.' }),
        );
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/students', name: 'students.index', component: Stub },
                { path: '/students/:id(\\d+)', component: StudentShowPage },
                { path: '/:pathMatch(.*)*', component: Stub },
            ],
        });
        await router.push('/students/404');
        await router.isReady();
        const wrapper = mount(
            defineComponent({ render: () => h(RouterView) }),
            {
                global: {
                    plugins: [router, pinia],
                    mocks: { $can: () => true },
                },
            },
        );
        await flushPromises();

        expect(wrapper.text()).toContain('Student not found');
        expect(wrapper.text()).toContain('All students');
        wrapper.unmount();
    });
});
