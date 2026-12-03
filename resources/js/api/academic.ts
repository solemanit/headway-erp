import type { AxiosProgressEvent, AxiosRequestConfig } from 'axios';
import type {
    Course,
    CourseBatchSummary,
    CourseCategory,
    CourseCategoryOption,
    CourseCategoryPayload,
    CourseDocument,
    CourseDocumentUpdatePayload,
    CourseDocumentUploadPayload,
    CourseModule,
    CourseModulePayload,
    CourseOption,
    CoursePayload,
    CourseStatistics,
    EmployeeOption,
    Promotion,
    PromotionPayload,
    PromotionValidateParams,
    PromotionValidation,
} from '@/types/academic';
import { downloadFile, openPdf, saveBlob } from '@/utils/download';
import {
    del,
    get,
    getBlob,
    getPaginated,
    post,
    postForm,
    put,
    type FormRequestConfig,
} from './http';
import type {
    ApiResponse,
    ListParams,
    MessageResponse,
    Paginated,
    RequestOptions,
} from './types';

/**
 * Academic API (routes/api/v1/academic.php): course categories, courses,
 * course modules, course documents and promotions, plus the employee and
 * batch look-ups the course screens need.
 */

/** Upload progress callback: 0–100. */
export type ProgressCallback = (percent: number) => void;

/** GET /courses/export?format=xlsx|pdf (+ the list filters) — used by ExportMenu. */
export const COURSE_EXPORT_URL = '/courses/export';

function withSignal(options?: RequestOptions): AxiosRequestConfig {
    return options?.signal ? { signal: options.signal } : {};
}

function searchParams(search: string): Record<string, unknown> | undefined {
    const term = search.trim();
    return term === '' ? undefined : { search: term };
}

/** Axios upload progress → whole percent (0–100). */
export function toPercent(event: AxiosProgressEvent): number {
    const total = event.total ?? 0;
    const ratio =
        event.progress ?? (total > 0 ? event.loaded / total : Number.NaN);
    if (!Number.isFinite(ratio)) {
        return 0;
    }

    return Math.max(0, Math.min(100, Math.round(ratio * 100)));
}

function uploadConfig(
    onProgress?: ProgressCallback,
    extra: FormRequestConfig = {},
): FormRequestConfig {
    return onProgress
        ? {
              ...extra,
              onUploadProgress: (event: AxiosProgressEvent) =>
                  onProgress(toPercent(event)),
          }
        : extra;
}

type FormScalar = string | number | boolean | Blob | null | undefined;

/** Multipart value: null clears the field (''), booleans are sent as 1/0. */
function appendValue(form: FormData, key: string, value: FormScalar): void {
    if (value === undefined) {
        return;
    }
    if (value === null) {
        form.append(key, '');
    } else if (value instanceof Blob) {
        form.append(key, value);
    } else if (typeof value === 'boolean') {
        form.append(key, value ? '1' : '0');
    } else {
        form.append(key, String(value));
    }
}

/* ------------------------------------------------------------------ *
 * Course categories (course_categories.*)
 * ------------------------------------------------------------------ */

/** GET /course-categories?search=&filter[is_active]=&sort=name|created_at|courses_count */
export function listCourseCategories(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<CourseCategory>> {
    return getPaginated<CourseCategory>(
        '/course-categories',
        params,
        withSignal(options),
    );
}

/** GET /course-categories/options?search= — active categories (max 50). */
export function fetchCourseCategoryOptions(
    search = '',
): Promise<ApiResponse<CourseCategoryOption[]>> {
    return get<CourseCategoryOption[]>(
        '/course-categories/options',
        searchParams(search),
        { silent: true },
    );
}

export function getCourseCategory(
    id: number,
): Promise<ApiResponse<CourseCategory>> {
    return get<CourseCategory>(`/course-categories/${id}`);
}

export function createCourseCategory(
    payload: CourseCategoryPayload,
): Promise<ApiResponse<CourseCategory>> {
    return post<CourseCategory>('/course-categories', payload);
}

export function updateCourseCategory(
    id: number,
    payload: CourseCategoryPayload,
): Promise<ApiResponse<CourseCategory>> {
    return put<CourseCategory>(`/course-categories/${id}`, payload);
}

/** 409 `category_has_courses` while courses still belong to it. */
export function deleteCourseCategory(id: number): Promise<MessageResponse> {
    return del(`/course-categories/${id}`);
}

/* ------------------------------------------------------------------ *
 * Courses (courses.*)
 * ------------------------------------------------------------------ */

/**
 * GET /courses?search=&filter[status|course_category_id|instructor_id|coordinator_id|
 * is_discount_eligible|start_date_from|start_date_to]=&sort=code|name|regular_fee|start_date|created_at
 * (category, instructor and coordinator are included by default).
 */
export function listCourses(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<Course>> {
    return getPaginated<Course>('/courses', params, withSignal(options));
}

/** GET /courses/options?search= — active courses (max 50). */
export function fetchCourseOptions(
    search = '',
): Promise<ApiResponse<CourseOption[]>> {
    return get<CourseOption[]>('/courses/options', searchParams(search), {
        silent: true,
    });
}

/** GET /courses/{id} — with category, staff, ordered modules and counts. */
export function getCourse(
    id: number,
    options?: RequestOptions,
): Promise<ApiResponse<Course>> {
    return get<Course>(`/courses/${id}`, undefined, {
        ...withSignal(options),
        silent: true,
    });
}

/**
 * Multipart body for POST /courses (mode "create") and PUT /courses/{id}
 * (mode "update", sent as POST + _method=PUT by postForm). `status` is only
 * sent on create (the API ignores it on update); a new `thumbnail` wins over
 * `remove_thumbnail`, which is only sent on update.
 */
export function buildCourseFormData(
    payload: CoursePayload,
    mode: 'create' | 'update',
): FormData {
    const form = new FormData();
    appendValue(form, 'code', payload.code);
    appendValue(form, 'name', payload.name);
    appendValue(form, 'course_category_id', payload.course_category_id);
    appendValue(form, 'description', payload.description);
    appendValue(form, 'duration', payload.duration);
    appendValue(form, 'duration_unit', payload.duration_unit);
    appendValue(form, 'regular_fee', payload.regular_fee);
    appendValue(form, 'is_discount_eligible', payload.is_discount_eligible);
    appendValue(form, 'start_date', payload.start_date);
    appendValue(form, 'end_date', payload.end_date);
    appendValue(form, 'instructor_id', payload.instructor_id);
    appendValue(form, 'coordinator_id', payload.coordinator_id);

    if (mode === 'create' && payload.status) {
        appendValue(form, 'status', payload.status);
    }
    if (payload.thumbnail instanceof Blob) {
        appendValue(form, 'thumbnail', payload.thumbnail);
    } else if (mode === 'update' && payload.remove_thumbnail === true) {
        appendValue(form, 'remove_thumbnail', true);
    }

    return form;
}

/** POST /courses (multipart, optional thumbnail). */
export function createCourse(
    payload: CoursePayload,
    onProgress?: ProgressCallback,
): Promise<ApiResponse<Course>> {
    return postForm<Course>(
        '/courses',
        buildCourseFormData(payload, 'create'),
        uploadConfig(onProgress),
    );
}

/** PUT /courses/{id} as multipart (thumbnail / remove_thumbnail); status is not changed here. */
export function updateCourse(
    id: number,
    payload: CoursePayload,
    onProgress?: ProgressCallback,
): Promise<ApiResponse<Course>> {
    return postForm<Course>(
        `/courses/${id}`,
        buildCourseFormData(payload, 'update'),
        uploadConfig(onProgress, { spoofMethod: 'PUT' }),
    );
}

/** 409 `course_has_enrollments` / `course_has_batches`. */
export function deleteCourse(id: number): Promise<MessageResponse> {
    return del(`/courses/${id}`);
}

/** New draft copy with the modules (no documents or batches). */
export function duplicateCourse(id: number): Promise<ApiResponse<Course>> {
    return post<Course>(`/courses/${id}/duplicate`);
}

/** draft | inactive | archived → active (409 `invalid_status_transition`). */
export function activateCourse(id: number): Promise<ApiResponse<Course>> {
    return post<Course>(`/courses/${id}/activate`);
}

/** active → inactive (409 `invalid_status_transition`). */
export function deactivateCourse(id: number): Promise<ApiResponse<Course>> {
    return post<Course>(`/courses/${id}/deactivate`);
}

/** Any status except archived → archived (409 `invalid_status_transition`). */
export function archiveCourse(id: number): Promise<ApiResponse<Course>> {
    return post<Course>(`/courses/${id}/archive`);
}

/** GET /courses/{id}/statistics */
export function getCourseStatistics(
    id: number,
    options?: RequestOptions,
): Promise<ApiResponse<CourseStatistics>> {
    return get<CourseStatistics>(`/courses/${id}/statistics`, undefined, {
        ...withSignal(options),
        silent: true,
    });
}

/* ------------------------------------------------------------------ *
 * Course modules (read: courses.view, write: courses.edit)
 * ------------------------------------------------------------------ */

/** GET /courses/{id}/modules — ordered by sort_order, with documents_count. */
export function listCourseModules(
    courseId: number,
): Promise<ApiResponse<CourseModule[]>> {
    return get<CourseModule[]>(`/courses/${courseId}/modules`);
}

/** Appended as the last module. */
export function createCourseModule(
    courseId: number,
    payload: CourseModulePayload,
): Promise<ApiResponse<CourseModule>> {
    return post<CourseModule>(`/courses/${courseId}/modules`, payload);
}

export function updateCourseModule(
    courseId: number,
    moduleId: number,
    payload: CourseModulePayload,
): Promise<ApiResponse<CourseModule>> {
    return put<CourseModule>(
        `/courses/${courseId}/modules/${moduleId}`,
        payload,
    );
}

/** The module's documents stay on the course without a module. */
export function deleteCourseModule(
    courseId: number,
    moduleId: number,
): Promise<MessageResponse> {
    return del(`/courses/${courseId}/modules/${moduleId}`);
}

/** POST /courses/{id}/modules/reorder — `ids` must list every module of the course once. */
export function reorderCourseModules(
    courseId: number,
    ids: readonly number[],
): Promise<ApiResponse<CourseModule[]>> {
    return post<CourseModule[]>(`/courses/${courseId}/modules/reorder`, {
        ids: [...ids],
    });
}

/* ------------------------------------------------------------------ *
 * Course documents (course_documents.*, private files)
 * ------------------------------------------------------------------ */

/**
 * GET /courses/{id}/documents?search=&filter[course_module_id]={id}|none
 *   &sort=title|created_at|updated_at|size_bytes|version
 */
export function listCourseDocuments(
    courseId: number,
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<CourseDocument>> {
    return getPaginated<CourseDocument>(
        `/courses/${courseId}/documents`,
        params,
        withSignal(options),
    );
}

/**
 * Multipart body for POST /courses/{id}/documents: files[] with titles[] at
 * the same index ('' lets the API default to the file name), plus the
 * optional description and module shared by every file.
 */
export function buildDocumentUploadFormData(
    payload: CourseDocumentUploadPayload,
): FormData {
    const form = new FormData();
    payload.files.forEach((file, index) => {
        form.append('files[]', file);
        form.append('titles[]', (payload.titles[index] ?? '').trim());
    });
    const description = payload.description?.trim() ?? '';
    if (description !== '') {
        form.append('description', description);
    }
    if (payload.course_module_id !== null) {
        form.append('course_module_id', String(payload.course_module_id));
    }

    return form;
}

/** Upload 1–10 documents; resolves with the created documents. */
export function uploadCourseDocuments(
    courseId: number,
    payload: CourseDocumentUploadPayload,
    onProgress?: ProgressCallback,
): Promise<ApiResponse<CourseDocument[]>> {
    return postForm<CourseDocument[]>(
        `/courses/${courseId}/documents`,
        buildDocumentUploadFormData(payload),
        uploadConfig(onProgress),
    );
}

/** PUT /course-documents/{id} — metadata only. */
export function updateCourseDocument(
    id: number,
    payload: CourseDocumentUpdatePayload,
): Promise<ApiResponse<CourseDocument>> {
    return put<CourseDocument>(`/course-documents/${id}`, payload);
}

/** POST /course-documents/{id}/replace — new file version (version + 1). */
export function replaceCourseDocument(
    id: number,
    file: File,
    onProgress?: ProgressCallback,
): Promise<ApiResponse<CourseDocument>> {
    const form = new FormData();
    form.append('file', file);

    return postForm<CourseDocument>(
        `/course-documents/${id}/replace`,
        form,
        uploadConfig(onProgress),
    );
}

export function deleteCourseDocument(id: number): Promise<MessageResponse> {
    return del(`/course-documents/${id}`);
}

type DocumentFile = Pick<CourseDocument, 'id' | 'mime_type' | 'original_name'>;

/** Saves the document under its original file name. */
export function downloadCourseDocument(document: DocumentFile): Promise<void> {
    return downloadFile(
        `/course-documents/${document.id}/download`,
        undefined,
        document.original_name,
    );
}

/** Only PDFs and images can be previewed inline (otherwise 422 `preview_unsupported`). */
export function isPreviewableMime(mimeType: string): boolean {
    const type = mimeType.toLowerCase();
    return type === 'application/pdf' || type.startsWith('image/');
}

/**
 * Opens GET /course-documents/{id}/preview in a new tab: PDFs through
 * openPdf(), images as a blob URL. Call it straight from the click handler
 * so the tab is opened before any await (pop-up blockers).
 */
export async function previewCourseDocument(
    document: DocumentFile,
): Promise<void> {
    const url = `/course-documents/${document.id}/preview`;
    if (document.mime_type.toLowerCase() === 'application/pdf') {
        await openPdf(url, undefined, document.original_name);
        return;
    }

    const tab = window.open('', '_blank');
    if (tab) {
        tab.opener = null;
    }
    try {
        const response = await getBlob(url);
        const blob =
            response.data.type !== ''
                ? response.data
                : new Blob([response.data], { type: document.mime_type });
        if (tab) {
            const objectUrl = URL.createObjectURL(blob);
            tab.location.href = objectUrl;
            window.setTimeout(() => URL.revokeObjectURL(objectUrl), 300_000);
        } else {
            saveBlob(blob, document.original_name);
        }
    } catch (error: unknown) {
        tab?.close();
        throw error;
    }
}

/* ------------------------------------------------------------------ *
 * Promotions (promotions.*)
 * ------------------------------------------------------------------ */

/**
 * GET /promotions?search=&filter[is_active|course_id|valid_on]=
 *   &sort=code|name|discount_value|starts_at|ends_at|used_count|created_at
 */
export function listPromotions(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<Promotion>> {
    return getPaginated<Promotion>('/promotions', params, withSignal(options));
}

export function getPromotion(id: number): Promise<ApiResponse<Promotion>> {
    return get<Promotion>(`/promotions/${id}`);
}

export function createPromotion(
    payload: PromotionPayload,
): Promise<ApiResponse<Promotion>> {
    return post<Promotion>('/promotions', payload);
}

/** 422 when max_uses drops below used_count. */
export function updatePromotion(
    id: number,
    payload: PromotionPayload,
): Promise<ApiResponse<Promotion>> {
    return put<Promotion>(`/promotions/${id}`, payload);
}

/** 409 `promotion_in_use` once the code has been used (deactivate it instead). */
export function deletePromotion(id: number): Promise<MessageResponse> {
    return del(`/promotions/${id}`);
}

/**
 * GET /promotions/validate?code=&course_id=&date= — always 200 with
 * {valid, reason, reason_code, promotion, regular_fee, discount_amount, final_fee}
 * (422 only for missing/invalid input).
 */
export function validatePromotion(
    params: PromotionValidateParams,
): Promise<ApiResponse<PromotionValidation>> {
    const query: Record<string, unknown> = {
        code: params.code.trim(),
        course_id: params.course_id,
    };
    if (params.date) {
        query.date = params.date;
    }

    return get<PromotionValidation>('/promotions/validate', query, {
        silent: true,
    });
}

/* ------------------------------------------------------------------ *
 * Look-ups owned by other modules
 * ------------------------------------------------------------------ */

/**
 * GET /employees/options?search=&instructors_only=1 — active employees (max 50)
 * for the course instructor/coordinator selects (allowed with courses.create/edit).
 */
export function fetchEmployeeOptions(
    search = '',
    instructorsOnly = false,
): Promise<ApiResponse<EmployeeOption[]>> {
    const params: Record<string, unknown> = { ...searchParams(search) };
    if (instructorsOnly) {
        params.instructors_only = 1;
    }

    return get<EmployeeOption[]>('/employees/options', params, {
        silent: true,
    });
}

/** GET /batches?filter[course_id]= — the course's batches, newest start first. */
export function listCourseBatches(
    courseId: number,
    params: ListParams = {},
    options?: RequestOptions,
): Promise<Paginated<CourseBatchSummary>> {
    return getPaginated<CourseBatchSummary>(
        '/batches',
        {
            sort: '-start_date',
            ...params,
            filter: { ...params.filter, course_id: courseId },
        },
        withSignal(options),
    );
}
