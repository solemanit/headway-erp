import type { AxiosProgressEvent, AxiosRequestConfig } from 'axios';
import type {
    ChangeStudentStatusPayload,
    CreateStudentPayload,
    StudentCourseOption,
    StudentDuplicateCheck,
    StudentDuplicateCheckParams,
    StudentEnrollment,
    StudentInvoice,
    StudentListItem,
    StudentOption,
    StudentPayment,
    StudentProfile,
    UpdateStudentPayload,
} from '@/types/students';
import { downloadFile, openPdf, printPdf } from '@/utils/download';
import { del, get, getPaginated, post, postForm, put } from './http';
import type {
    ApiResponse,
    ListParams,
    MessageResponse,
    Paginated,
    RequestOptions,
} from './types';

/**
 * Students API (routes/api/v1/students.php). Permissions are enforced by
 * App\Policies\StudentPolicy; the UI only hides what the user cannot do.
 */

/** Upload progress callback: percentage 0–100. */
export type UploadProgress = (percent: number) => void;

export interface StudentWriteOptions {
    onUploadProgress?: UploadProgress;
}

function withSignal(options?: RequestOptions): AxiosRequestConfig {
    return options?.signal ? { signal: options.signal } : {};
}

function progressConfig(onProgress?: UploadProgress): AxiosRequestConfig {
    if (!onProgress) {
        return {};
    }

    return {
        onUploadProgress: (event: AxiosProgressEvent) => {
            const total = event.total ?? 0;
            onProgress(
                total > 0
                    ? Math.min(100, Math.round((event.loaded / total) * 100))
                    : 0,
            );
        },
    };
}

/** True when the payload carries a new photo and must be sent as multipart. */
function hasPhoto(payload: { photo?: File }): payload is { photo: File } {
    return typeof File !== 'undefined' && payload.photo instanceof File;
}

/** JSON body without an empty `photo` key. */
function jsonBody<T extends { photo?: File }>(payload: T): Omit<T, 'photo'> {
    const { photo: _photo, ...rest } = payload;

    return rest;
}

/* ------------------------------------------------------------------ *
 * List, options, duplicates
 * ------------------------------------------------------------------ */

/**
 * GET /students — ?search= (code, name, phone, email),
 * filter[status|gender|registration_from|registration_to|course_id|batch_id|has_due],
 * sort = student_code | name | registration_date | created_at (default -created_at).
 */
export function listStudents(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<StudentListItem>> {
    return getPaginated<StudentListItem>(
        '/students',
        params,
        withSignal(options),
    );
}

/** GET /students/options?search= — active students (max 20) for select boxes. */
export function fetchStudentOptions(
    search = '',
    options?: RequestOptions,
): Promise<ApiResponse<StudentOption[]>> {
    return get<StudentOption[]>(
        '/students/options',
        search.trim() !== '' ? { search: search.trim() } : undefined,
        { ...withSignal(options), silent: true },
    );
}

/**
 * GET /students/check-duplicate?phone=&email=&name=&exclude_id= — early
 * warning while filling the form (phone or email required). Silent: a failed
 * check simply shows no warning.
 */
export function checkStudentDuplicates(
    params: StudentDuplicateCheckParams,
    options?: RequestOptions,
): Promise<ApiResponse<StudentDuplicateCheck>> {
    return get<StudentDuplicateCheck>(
        '/students/check-duplicate',
        { ...params },
        { ...withSignal(options), silent: true },
    );
}

/** Export path for ExportMenu (students.export; same filters as the list). */
export const STUDENT_EXPORT_URL = '/students/export';

/* ------------------------------------------------------------------ *
 * Profile CRUD
 * ------------------------------------------------------------------ */

/** GET /students/{id} — profile with summary, created/updated by and `can`. */
export function getStudent(
    id: number,
    options?: RequestOptions,
): Promise<ApiResponse<StudentProfile>> {
    return get<StudentProfile>(`/students/${id}`, undefined, {
        ...withSignal(options),
        silent: true,
    });
}

/**
 * POST /students — JSON, or multipart when a photo is attached.
 * 422 `possible_duplicate` (with top-level `matches`) when a student with the
 * same name and phone exists; resend with `confirm_duplicate: true`.
 */
export function createStudent(
    payload: CreateStudentPayload,
    options: StudentWriteOptions = {},
): Promise<ApiResponse<StudentProfile>> {
    if (hasPhoto(payload)) {
        return postForm<StudentProfile>(
            '/students',
            { ...payload },
            progressConfig(options.onUploadProgress),
        );
    }

    return post<StudentProfile>('/students', jsonBody(payload));
}

/**
 * PUT /students/{id} — JSON, or multipart (POST + _method=PUT) when a new
 * photo is attached. Status is not changed here (see changeStudentStatus).
 */
export function updateStudent(
    id: number,
    payload: UpdateStudentPayload,
    options: StudentWriteOptions = {},
): Promise<ApiResponse<StudentProfile>> {
    if (hasPhoto(payload)) {
        return postForm<StudentProfile>(
            `/students/${id}`,
            { ...payload },
            {
                spoofMethod: 'PUT',
                ...progressConfig(options.onUploadProgress),
            },
        );
    }

    return put<StudentProfile>(`/students/${id}`, jsonBody(payload));
}

/** DELETE /students/{id} — 409 `student_has_enrollments` once enrolled. */
export function deleteStudent(id: number): Promise<MessageResponse> {
    return del(`/students/${id}`);
}

/**
 * POST /students/{id}/status — a reason is required for suspended/inactive;
 * 409 `status_unchanged` when the status is already the requested one.
 */
export function changeStudentStatus(
    id: number,
    payload: ChangeStudentStatusPayload,
): Promise<ApiResponse<StudentProfile>> {
    const reason = payload.reason?.trim() ?? '';

    return post<StudentProfile>(`/students/${id}/status`, {
        status: payload.status,
        reason: reason === '' ? null : reason,
    });
}

/** POST /students/{id}/photo — replaces the photo (students.edit). */
export function uploadStudentPhoto(
    id: number,
    photo: File,
    onUploadProgress?: UploadProgress,
): Promise<ApiResponse<StudentProfile>> {
    return postForm<StudentProfile>(
        `/students/${id}/photo`,
        { photo },
        progressConfig(onUploadProgress),
    );
}

/* ------------------------------------------------------------------ *
 * History (needs enrollments/invoices/payments.view as well)
 * ------------------------------------------------------------------ */

/** GET /students/{id}/enrollments — newest first. */
export function listStudentEnrollments(
    id: number,
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<StudentEnrollment>> {
    return getPaginated<StudentEnrollment>(
        `/students/${id}/enrollments`,
        params,
        withSignal(options),
    );
}

/** GET /students/{id}/invoices — newest first, with `is_overdue`. */
export function listStudentInvoices(
    id: number,
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<StudentInvoice>> {
    return getPaginated<StudentInvoice>(
        `/students/${id}/invoices`,
        params,
        withSignal(options),
    );
}

/** GET /students/{id}/payments — completed and voided payments. */
export function listStudentPayments(
    id: number,
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<StudentPayment>> {
    return getPaginated<StudentPayment>(
        `/students/${id}/payments`,
        params,
        withSignal(options),
    );
}

/* ------------------------------------------------------------------ *
 * Registration form PDF (students.print)
 * ------------------------------------------------------------------ */

export function studentRegistrationPdfUrl(id: number): string {
    return `/students/${id}/registration-pdf`;
}

function registrationFileName(code: string): string {
    return `${code.trim() !== '' ? code.trim() : 'student'}-registration-form.pdf`;
}

/** Open the registration form inline in a new tab. */
export function openRegistrationForm(id: number, code = ''): Promise<void> {
    return openPdf(
        studentRegistrationPdfUrl(id),
        undefined,
        registrationFileName(code),
    );
}

/** Download the registration form (?download=1). */
export function downloadRegistrationForm(id: number, code = ''): Promise<void> {
    return downloadFile(
        studentRegistrationPdfUrl(id),
        { download: 1 },
        registrationFileName(code),
    );
}

/** Open the browser print dialog for the registration form. */
export function printRegistrationForm(id: number): Promise<void> {
    return printPdf(studentRegistrationPdfUrl(id));
}

/* ------------------------------------------------------------------ *
 * Course options for the list filter (GET /courses/options, Academic)
 * ------------------------------------------------------------------ */

/** Permissions that may load /courses/options (App\Policies\CoursePolicy). */
export const COURSE_OPTION_PERMISSIONS: readonly string[] = [
    'courses.view',
    'enrollments.create',
    'enrollments.edit',
    'batches.create',
    'batches.edit',
    'promotions.create',
    'promotions.edit',
];

/** GET /courses/options?search= — active courses (max 50). */
export function fetchCourseFilterOptions(
    search = '',
    options?: RequestOptions,
): Promise<ApiResponse<StudentCourseOption[]>> {
    return get<StudentCourseOption[]>(
        '/courses/options',
        search.trim() !== '' ? { search: search.trim() } : undefined,
        { ...withSignal(options), silent: true },
    );
}
