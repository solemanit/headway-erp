import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { ApiError } from '@/api/types';
import FileUploader from '@/components/ui/FileUploader.vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import type { StudentProfile } from '@/types/students';
import StudentForm from '../StudentForm.vue';

const api = vi.hoisted(() => ({
    createStudent: vi.fn(),
    updateStudent: vi.fn(),
    getStudent: vi.fn(),
    checkStudentDuplicates: vi.fn(),
}));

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

function savedProfile(overrides: Partial<StudentProfile> = {}): StudentProfile {
    return {
        id: 12,
        student_code: 'HIT-2026-00012',
        name: 'Rahim Uddin',
        father_name: 'Abdul Karim',
        mother_name: 'Rokeya Begum',
        phone: '01711-223344',
        alt_phone: null,
        email: null,
        gender: 'male',
        gender_label: 'Male',
        date_of_birth: null,
        age: null,
        present_address: 'Dhanmondi, Dhaka',
        permanent_address: 'Dhanmondi, Dhaka',
        emergency_contact_name: null,
        emergency_contact_phone: null,
        emergency_contact_relation: null,
        registration_date: '2026-12-03',
        status: 'active',
        status_label: 'Active',
        notes: null,
        photo_url: '/api/v1/students/12/photo?v=abc123',
        created_at: null,
        updated_at: null,
        summary: {
            enrollments_count: 0,
            active_enrollments_count: 0,
            total_billed: '0.00',
            total_paid: '0.00',
            total_due: '0.00',
        },
        created_by: null,
        updated_by: null,
        can: {
            edit: true,
            change_status: true,
            delete: true,
            print: true,
            view_enrollments: true,
            view_invoices: true,
            view_payments: true,
            enroll: true,
        },
        ...overrides,
    };
}

function duplicateError(): ApiError {
    const errors = {
        phone: ['A student with this name and phone number already exists.'],
    };
    return new ApiError({
        status: 422,
        message:
            'A student with the same name and phone number is already registered.',
        code: 'possible_duplicate',
        errors,
        data: {
            code: 'possible_duplicate',
            errors,
            matches: [
                {
                    id: 41,
                    student_code: 'HIT-2026-50001',
                    name: 'Rahim Uddin',
                    father_name: 'Abdul Karim',
                    phone: '01711223344',
                    email: null,
                    status: 'active',
                    status_label: 'Active',
                    registration_date: '2026-06-01',
                    photo_url: null,
                    matched_on: ['phone', 'name'],
                    is_strong: true,
                },
            ],
        },
    });
}

const Stub = defineComponent({ render: () => h('div') });

async function mountForm(studentId: number | null = null) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/students', name: 'students.index', component: Stub },
            {
                path: '/students/create',
                name: 'students.create',
                component: defineComponent({
                    render: () => h(StudentForm),
                }),
            },
            {
                path: '/students/:id(\\d+)',
                name: 'students.show',
                component: Stub,
            },
            {
                path: '/students/:id(\\d+)/edit',
                name: 'students.edit',
                component: defineComponent({
                    render: () => h(StudentForm, { studentId }),
                }),
            },
            // The breadcrumbs link to the dashboard.
            { path: '/:pathMatch(.*)*', component: Stub },
        ],
    });
    await router.push(
        studentId === null ? '/students/create' : `/students/${studentId}/edit`,
    );
    await router.isReady();
    const wrapper = mount(defineComponent({ render: () => h(RouterView) }), {
        attachTo: document.body,
        global: { plugins: [router, pinia], mocks: { $can: () => true } },
    });
    await flushPromises();

    return { wrapper, router };
}

function input(wrapper: VueWrapper, label: string) {
    const field = wrapper
        .findAllComponents(FormInput)
        .find((component) => component.props('label') === label);
    if (!field) {
        throw new Error(`No input labelled "${label}"`);
    }
    return field.find('input');
}

function textarea(wrapper: VueWrapper, label: string) {
    const field = wrapper
        .findAllComponents(FormTextarea)
        .find((component) => component.props('label') === label);
    if (!field) {
        throw new Error(`No textarea labelled "${label}"`);
    }
    return field.find('textarea');
}

async function select(wrapper: VueWrapper, label: string, value: string) {
    const field = wrapper
        .findAllComponents(FormSelect)
        .find((component) => component.props('label') === label);
    if (!field) {
        throw new Error(`No select labelled "${label}"`);
    }
    field.vm.$emit('update:modelValue', value);
    await flushPromises();
}

async function fillRequired(wrapper: VueWrapper): Promise<void> {
    await input(wrapper, 'Full name').setValue('Rahim Uddin');
    await input(wrapper, 'Father’s name').setValue('Abdul Karim');
    await input(wrapper, 'Mother’s name').setValue('Rokeya Begum');
    await input(wrapper, 'Phone').setValue('01711-223344');
    await select(wrapper, 'Gender', 'male');
}

function buttonByText(text: string): HTMLButtonElement {
    const button = Array.from(document.querySelectorAll('button')).find(
        (element) => element.textContent?.trim() === text,
    );
    if (!button) {
        throw new Error(`No button "${text}"`);
    }
    return button;
}

describe('StudentForm', () => {
    beforeEach(() => {
        for (const fn of [...Object.values(api), ...Object.values(toast)]) {
            fn.mockReset();
        }
        api.checkStudentDuplicates.mockResolvedValue({
            data: {
                has_matches: false,
                requires_confirmation: false,
                matches: [],
            },
        });
        URL.createObjectURL = vi.fn(() => 'blob:preview');
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('registers a student, copying the present address, and opens the profile', async () => {
        api.createStudent.mockResolvedValue({
            success: true,
            message: 'Student registered successfully.',
            data: savedProfile(),
        });
        const { wrapper, router } = await mountForm();

        await fillRequired(wrapper);
        await textarea(wrapper, 'Present address').setValue('Dhanmondi, Dhaka');
        wrapper
            .findAllComponents(FormCheckbox)[0]
            ?.vm.$emit('update:modelValue', true);
        await flushPromises();
        expect(
            (
                textarea(wrapper, 'Permanent address')
                    .element as HTMLTextAreaElement
            ).value,
        ).toBe('Dhanmondi, Dhaka');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.createStudent).toHaveBeenCalledTimes(1);
        const [payload, options] = api.createStudent.mock.calls[0] ?? [];
        expect(payload).toMatchObject({
            name: 'Rahim Uddin',
            phone: '01711-223344',
            gender: 'male',
            status: 'active',
            present_address: 'Dhanmondi, Dhaka',
            permanent_address: 'Dhanmondi, Dhaka',
        });
        expect(payload).not.toHaveProperty('photo');
        expect(payload).not.toHaveProperty('confirm_duplicate');
        expect(options).toEqual({});
        expect(toast.success).toHaveBeenCalledWith(
            'Student registered successfully.',
        );
        expect(router.currentRoute.value.name).toBe('students.show');
        expect(router.currentRoute.value.params.id).toBe('12');
        wrapper.unmount();
    });

    it('sends the photo with upload progress when one is chosen', async () => {
        api.createStudent.mockResolvedValue({
            success: true,
            message: 'Student registered successfully.',
            data: savedProfile(),
        });
        const { wrapper } = await mountForm();
        await fillRequired(wrapper);
        const file = new File(['png'], 'rahim.png', { type: 'image/png' });

        wrapper
            .findComponent(FileUploader)
            .vm.$emit('update:modelValue', [file]);
        await flushPromises();
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        const [payload, options] = api.createStudent.mock.calls[0] ?? [];
        expect(payload.photo).toBe(file);
        expect(typeof options.onUploadProgress).toBe('function');
        wrapper.unmount();
    });

    it('asks to confirm a possible duplicate and resubmits with confirm_duplicate', async () => {
        api.createStudent
            .mockRejectedValueOnce(duplicateError())
            .mockResolvedValueOnce({
                success: true,
                message: 'Student registered successfully.',
                data: savedProfile({ id: 13 }),
            });
        const { wrapper, router } = await mountForm();
        await fillRequired(wrapper);

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(document.body.textContent).toContain(
            'Possible duplicate student',
        );
        expect(document.body.textContent).toContain('HIT-2026-50001');
        expect(router.currentRoute.value.name).toBe('students.create');

        buttonByText('Register anyway').click();
        await flushPromises();

        expect(api.createStudent).toHaveBeenCalledTimes(2);
        expect(api.createStudent.mock.calls[1]?.[0]).toMatchObject({
            confirm_duplicate: true,
        });
        expect(router.currentRoute.value.params.id).toBe('13');
        wrapper.unmount();
    });

    it('edits a student: loads the profile, removes the photo, never sends the status', async () => {
        api.getStudent.mockResolvedValue({
            success: true,
            message: null,
            data: savedProfile(),
        });
        api.updateStudent.mockResolvedValue({
            success: true,
            message: 'Student updated successfully.',
            data: savedProfile({ photo_url: null }),
        });
        const { wrapper, router } = await mountForm(12);

        expect(api.getStudent).toHaveBeenCalledWith(12);
        expect(
            (input(wrapper, 'Full name').element as HTMLInputElement).value,
        ).toBe('Rahim Uddin');
        // Status changes have their own action on the profile page.
        expect(
            wrapper
                .findAllComponents(FormSelect)
                .some((component) => component.props('label') === 'Status'),
        ).toBe(false);

        buttonByText('Remove photo').click();
        await flushPromises();
        await input(wrapper, 'Alternative phone').setValue('01811 223344');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.updateStudent).toHaveBeenCalledTimes(1);
        const [id, payload] = api.updateStudent.mock.calls[0] ?? [];
        expect(id).toBe(12);
        expect(payload).toMatchObject({
            alt_phone: '01811 223344',
            remove_photo: true,
        });
        expect(payload).not.toHaveProperty('status');
        expect(payload).not.toHaveProperty('photo');
        expect(router.currentRoute.value.name).toBe('students.show');
        wrapper.unmount();
    });

    it('shows server validation errors under the fields', async () => {
        api.createStudent.mockRejectedValue(
            new ApiError({
                status: 422,
                message: 'The given data was invalid.',
                errors: {
                    father_name: ['The father name field is required.'],
                },
            }),
        );
        const { wrapper, router } = await mountForm();
        await input(wrapper, 'Full name').setValue('Rahim Uddin');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The father name field is required.');
        expect(router.currentRoute.value.name).toBe('students.create');
        wrapper.unmount();
    });
});
