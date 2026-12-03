import type { AxiosProgressEvent, AxiosRequestConfig } from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import type {
    CreateStudentPayload,
    UpdateStudentPayload,
} from '@/types/students';
import {
    changeStudentStatus,
    checkStudentDuplicates,
    createStudent,
    deleteStudent,
    downloadRegistrationForm,
    fetchCourseFilterOptions,
    fetchStudentOptions,
    getStudent,
    listStudentEnrollments,
    listStudentInvoices,
    listStudentPayments,
    listStudents,
    openRegistrationForm,
    printRegistrationForm,
    STUDENT_EXPORT_URL,
    studentRegistrationPdfUrl,
    updateStudent,
    uploadStudentPhoto,
} from '../students';

/** The shape of the mocked `@/api/http` helpers: any arguments, an envelope back. */
type HttpHelper = (...args: unknown[]) => Promise<unknown>;

const http = vi.hoisted(() => {
    const envelope: HttpHelper = () =>
        Promise.resolve({ success: true, message: 'ok', data: {} });
    return {
        get: vi.fn<HttpHelper>(envelope),
        getPaginated: vi.fn<HttpHelper>(envelope),
        post: vi.fn<HttpHelper>(envelope),
        put: vi.fn<HttpHelper>(envelope),
        del: vi.fn<HttpHelper>(envelope),
        postForm: vi.fn<HttpHelper>(envelope),
    };
});

const download = vi.hoisted(() => ({
    downloadFile: vi.fn(() => Promise.resolve()),
    openPdf: vi.fn(() => Promise.resolve()),
    printPdf: vi.fn(() => Promise.resolve()),
}));

vi.mock('../http', () => http);
vi.mock('@/utils/download', () => download);

function profile(
    overrides: Partial<CreateStudentPayload> = {},
): CreateStudentPayload {
    return {
        name: 'Rahim Uddin',
        father_name: 'Abdul Karim',
        mother_name: 'Rokeya Begum',
        phone: '01711-223344',
        alt_phone: null,
        email: 'rahim@example.com',
        gender: 'male',
        date_of_birth: '2002-05-14',
        present_address: 'Dhanmondi, Dhaka',
        permanent_address: 'Mymensingh',
        emergency_contact_name: null,
        emergency_contact_phone: null,
        emergency_contact_relation: null,
        registration_date: null,
        notes: null,
        ...overrides,
    };
}

function photo(): File {
    return new File(['jpeg-bytes'], 'rahim.jpg', { type: 'image/jpeg' });
}

/** The axios config passed as the n-th argument of a mocked helper call. */
function configOf(
    mock: { mock: { calls: unknown[][] } },
    argument: number,
    call = 0,
): AxiosRequestConfig {
    return (mock.mock.calls[call]?.[argument] ?? {}) as AxiosRequestConfig;
}

describe('students API', () => {
    beforeEach(() => {
        for (const fn of Object.values(http)) {
            fn.mockClear();
        }
        for (const fn of Object.values(download)) {
            fn.mockClear();
        }
    });

    it('lists students with the table params and abort signal', async () => {
        const controller = new AbortController();
        const params = {
            page: 2,
            per_page: 15,
            search: 'rahim',
            sort: '-registration_date',
            filter: { status: ['active', 'suspended'], has_due: '1' },
        };

        await listStudents(params, { signal: controller.signal });

        expect(http.getPaginated).toHaveBeenCalledWith('/students', params, {
            signal: controller.signal,
        });
    });

    it('loads options with a trimmed search, silently', async () => {
        await fetchStudentOptions('  HIT-2026 ');
        expect(http.get).toHaveBeenCalledWith(
            '/students/options',
            { search: 'HIT-2026' },
            { silent: true },
        );

        await fetchStudentOptions('   ');
        expect(http.get).toHaveBeenLastCalledWith(
            '/students/options',
            undefined,
            { silent: true },
        );
    });

    it('checks duplicates silently with the given query', async () => {
        const controller = new AbortController();
        await checkStudentDuplicates(
            { phone: '01711223344', name: 'Rahim Uddin', exclude_id: 7 },
            { signal: controller.signal },
        );

        expect(http.get).toHaveBeenCalledWith(
            '/students/check-duplicate',
            { phone: '01711223344', name: 'Rahim Uddin', exclude_id: 7 },
            { signal: controller.signal, silent: true },
        );
    });

    it('loads a profile silently (the page shows its own error state)', async () => {
        await getStudent(12);
        expect(http.get).toHaveBeenCalledWith('/students/12', undefined, {
            silent: true,
        });
    });

    it('registers as JSON when no photo is attached', async () => {
        await createStudent(profile({ status: 'active' }));

        expect(http.postForm).not.toHaveBeenCalled();
        expect(http.post).toHaveBeenCalledTimes(1);
        const body = http.post.mock.calls[0]?.[1] as Record<string, unknown>;
        expect(http.post.mock.calls[0]?.[0]).toBe('/students');
        expect(body).toMatchObject({ name: 'Rahim Uddin', status: 'active' });
        expect(body).not.toHaveProperty('photo');
    });

    it('registers as multipart with upload progress when a photo is attached', async () => {
        const file = photo();
        const progress = vi.fn();

        await createStudent(profile({ photo: file, confirm_duplicate: true }), {
            onUploadProgress: progress,
        });

        expect(http.post).not.toHaveBeenCalled();
        expect(http.postForm).toHaveBeenCalledTimes(1);
        expect(http.postForm.mock.calls[0]?.[0]).toBe('/students');
        const body = http.postForm.mock.calls[0]?.[1] as Record<
            string,
            unknown
        >;
        expect(body.photo).toBe(file);
        expect(body.confirm_duplicate).toBe(true);

        const config = configOf(http.postForm, 2);
        config.onUploadProgress?.({
            loaded: 50,
            total: 200,
        } as AxiosProgressEvent);
        config.onUploadProgress?.({
            loaded: 10,
            total: undefined,
        } as AxiosProgressEvent);
        expect(progress).toHaveBeenNthCalledWith(1, 25);
        expect(progress).toHaveBeenNthCalledWith(2, 0);
    });

    it('updates with PUT, or POST + _method=PUT when a new photo is attached', async () => {
        const payload: UpdateStudentPayload = {
            ...profile(),
            remove_photo: true,
        };
        await updateStudent(5, payload);
        expect(http.put).toHaveBeenCalledWith(
            '/students/5',
            expect.objectContaining({ remove_photo: true }),
        );

        const file = photo();
        await updateStudent(5, { ...profile(), photo: file });
        expect(http.postForm).toHaveBeenCalledWith(
            '/students/5',
            expect.objectContaining({ photo: file }),
            expect.objectContaining({ spoofMethod: 'PUT' }),
        );
    });

    it('deletes a student', async () => {
        await deleteStudent(9);
        expect(http.del).toHaveBeenCalledWith('/students/9');
    });

    it('changes the status with a trimmed reason (blank becomes null)', async () => {
        await changeStudentStatus(3, {
            status: 'suspended',
            reason: '  Unpaid fees  ',
        });
        expect(http.post).toHaveBeenCalledWith('/students/3/status', {
            status: 'suspended',
            reason: 'Unpaid fees',
        });

        await changeStudentStatus(3, { status: 'active', reason: '   ' });
        expect(http.post).toHaveBeenLastCalledWith('/students/3/status', {
            status: 'active',
            reason: null,
        });
    });

    it('uploads a photo as multipart', async () => {
        const file = photo();
        await uploadStudentPhoto(4, file);
        expect(http.postForm).toHaveBeenCalledWith(
            '/students/4/photo',
            { photo: file },
            {},
        );
    });

    it('loads the history lists', async () => {
        const params = { page: 1, per_page: 10 };
        await listStudentEnrollments(8, params);
        await listStudentInvoices(8, params);
        await listStudentPayments(8, params);

        expect(http.getPaginated.mock.calls.map((call) => call[0])).toEqual([
            '/students/8/enrollments',
            '/students/8/invoices',
            '/students/8/payments',
        ]);
        expect(http.getPaginated.mock.calls[0]?.[1]).toEqual(params);
    });

    it('opens, downloads and prints the registration form', async () => {
        expect(studentRegistrationPdfUrl(6)).toBe(
            '/students/6/registration-pdf',
        );

        await openRegistrationForm(6, 'HIT-2026-00006');
        expect(download.openPdf).toHaveBeenCalledWith(
            '/students/6/registration-pdf',
            undefined,
            'HIT-2026-00006-registration-form.pdf',
        );

        await downloadRegistrationForm(6, 'HIT-2026-00006');
        expect(download.downloadFile).toHaveBeenCalledWith(
            '/students/6/registration-pdf',
            { download: 1 },
            'HIT-2026-00006-registration-form.pdf',
        );

        await printRegistrationForm(6);
        expect(download.printPdf).toHaveBeenCalledWith(
            '/students/6/registration-pdf',
        );
    });

    it('exposes the export URL and course filter options', async () => {
        expect(STUDENT_EXPORT_URL).toBe('/students/export');

        await fetchCourseFilterOptions(' web ');
        expect(http.get).toHaveBeenCalledWith(
            '/courses/options',
            { search: 'web' },
            { silent: true },
        );
    });
});
