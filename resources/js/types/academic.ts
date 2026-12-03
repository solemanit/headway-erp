/**
 * Academic module types (routes/api/v1/academic.php): course categories,
 * courses, course modules, course documents and promotions. Shapes mirror
 * app/Http/Resources/V1/Academic/*. Money and decimal hours are strings.
 */
import type { Option } from '@/api/types';

/* ------------------------------------------------------------------ *
 * Shared
 * ------------------------------------------------------------------ */

/** App\Enums\CourseStatus */
export type CourseStatus = 'draft' | 'active' | 'inactive' | 'archived';

/** App\Enums\DurationUnit */
export type DurationUnit = 'days' | 'weeks' | 'months';

/** Promotion discount types accepted by the API (App\Enums\DiscountType minus "none"). */
export type DiscountType = 'fixed' | 'percentage';

/** PromotionResource::status() — whether the code can be used today. */
export type PromotionStatus =
    | 'active'
    | 'scheduled'
    | 'expired'
    | 'inactive'
    | 'exhausted';

/** Employee reference embedded in course/batch resources. */
export interface EmployeeSummary {
    id: number;
    employee_code: string;
    name: string;
}

/** GET /employees/options (EmployeeOptionResource). */
export interface EmployeeOption extends Option {
    id: number;
    label: string;
    employee_code: string;
    name: string;
    designation: string | null;
    department_id: number | null;
    is_instructor: boolean;
}

/* ------------------------------------------------------------------ *
 * Course categories
 * ------------------------------------------------------------------ */

export interface CourseCategory {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean;
    /** Present on lists, show, create and update responses. */
    courses_count?: number;
    created_at: string | null;
    updated_at: string | null;
    can?: { edit: boolean; delete: boolean };
}

/** GET /course-categories/options — active categories (max 50). */
export interface CourseCategoryOption extends Option {
    id: number;
    label: string;
    name: string;
    slug: string;
}

export interface CourseCategoryPayload {
    name: string;
    description: string | null;
    is_active: boolean;
}

/* ------------------------------------------------------------------ *
 * Courses
 * ------------------------------------------------------------------ */

export interface CourseCategoryRef {
    id: number;
    name: string;
    slug: string;
}

/** `can` hints on CourseResource (state-dependent status actions included). */
export interface CourseAbilities {
    edit: boolean;
    delete: boolean;
    duplicate: boolean;
    activate: boolean;
    deactivate: boolean;
    archive: boolean;
    upload_documents: boolean;
}

export interface CourseModule {
    id: number;
    course_id: number;
    title: string;
    description: string | null;
    sort_order: number;
    /** Decimal string ("7.50") or null. */
    duration_hours: string | null;
    documents_count?: number;
    created_at: string | null;
    updated_at: string | null;
}

export interface CourseModulePayload {
    title: string;
    description: string | null;
    duration_hours: string | null;
}

export interface Course {
    id: number;
    code: string;
    name: string;
    course_category_id: number | null;
    category?: CourseCategoryRef | null;
    description: string | null;
    duration: number;
    duration_unit: DurationUnit;
    duration_unit_label: string;
    /** e.g. "3 Months", "1 Week". */
    duration_label: string;
    regular_fee: string;
    is_discount_eligible: boolean;
    thumbnail_url: string | null;
    status: CourseStatus;
    status_label: string;
    start_date: string | null;
    end_date: string | null;
    coordinator_id: number | null;
    coordinator?: EmployeeSummary | null;
    instructor_id: number | null;
    instructor?: EmployeeSummary | null;
    archived_at: string | null;
    enrollments_count?: number;
    active_enrollments_count?: number;
    batches_count?: number;
    documents_count?: number;
    /** Detail responses only. */
    modules_count?: number;
    /** Detail responses only, ordered by sort_order. */
    modules?: CourseModule[];
    created_at: string | null;
    updated_at: string | null;
    can?: CourseAbilities;
}

/** GET /courses/options — active courses (max 50). */
export interface CourseOption extends Option {
    id: number;
    /** "CODE · Name" */
    label: string;
    code: string;
    name: string;
    regular_fee: string;
    is_discount_eligible: boolean;
}

/**
 * Body of POST /courses and PUT /courses/{id} (sent as multipart).
 * `status` is honoured on create only; `remove_thumbnail` on update only.
 */
export interface CoursePayload {
    code: string;
    name: string;
    course_category_id: number | null;
    description: string | null;
    duration: number | null;
    duration_unit: DurationUnit;
    regular_fee: string | null;
    is_discount_eligible: boolean;
    start_date: string | null;
    end_date: string | null;
    instructor_id: number | null;
    coordinator_id: number | null;
    status?: CourseStatus;
    thumbnail?: File | null;
    remove_thumbnail?: boolean;
}

export interface StatusCount {
    status: string;
    label: string;
    count: number;
}

export interface MonthlyCount {
    /** "2026-01" */
    month: string;
    /** "Jan 2026" */
    label: string;
    count: number;
}

/** GET /courses/{id}/statistics */
export interface CourseStatistics {
    course: { id: number; code: string; name: string };
    enrollments: { total: number; active: number; by_status: StatusCount[] };
    revenue?: { total: string; collected: string; outstanding: string };
    batches: { total: number; by_status: StatusCount[] };
    documents_count: number;
    modules_count: number;
    monthly_enrollments: MonthlyCount[];
}

/* ------------------------------------------------------------------ *
 * Course documents
 * ------------------------------------------------------------------ */

export interface CourseDocumentAbilities {
    edit: boolean;
    replace: boolean;
    delete: boolean;
}

export interface CourseDocument {
    id: number;
    course_id: number;
    course?: { id: number; code: string; name: string } | null;
    course_module_id: number | null;
    module?: { id: number; title: string } | null;
    title: string;
    description: string | null;
    original_name: string;
    mime_type: string;
    extension: string;
    size_bytes: number;
    /** e.g. "120.0 KB" */
    size_label: string;
    version: number;
    uploaded_by: number | null;
    uploader?: { id: number; name: string } | null;
    /** PDFs and images can be shown inline. */
    previewable: boolean;
    /** Absolute API URLs; the SPA uses the relative endpoints instead. */
    download_url: string;
    preview_url: string | null;
    created_at: string | null;
    updated_at: string | null;
    can?: CourseDocumentAbilities;
}

/** POST /courses/{id}/documents (multipart). `titles` align with `files` by index. */
export interface CourseDocumentUploadPayload {
    files: File[];
    titles: string[];
    description: string | null;
    course_module_id: number | null;
}

export interface CourseDocumentUpdatePayload {
    title: string;
    description: string | null;
    course_module_id: number | null;
}

/* ------------------------------------------------------------------ *
 * Batches (read-only summary for the course detail page)
 * ------------------------------------------------------------------ */

/** Subset of BatchResource used on the course's Batches tab. */
export interface CourseBatchSummary {
    id: number;
    code: string;
    name: string;
    course_id: number;
    instructor?: EmployeeSummary | null;
    start_date: string | null;
    end_date: string | null;
    capacity: number | null;
    active_enrollments_count?: number;
    available_seats?: number | null;
    status: string;
    status_label: string;
}

/* ------------------------------------------------------------------ *
 * Promotions
 * ------------------------------------------------------------------ */

export interface Promotion {
    id: number;
    code: string;
    name: string;
    description: string | null;
    discount_type: DiscountType;
    discount_type_label: string;
    /** "15.00" (percent) or "500.00" (money). */
    discount_value: string;
    course_id: number | null;
    course?: { id: number; code: string; name: string } | null;
    applies_to_all_courses: boolean;
    starts_at: string | null;
    ends_at: string | null;
    max_uses: number | null;
    used_count: number;
    remaining_uses: number | null;
    is_active: boolean;
    status: PromotionStatus;
    status_label: string;
    created_at: string | null;
    updated_at: string | null;
    can?: { edit: boolean; delete: boolean };
}

export interface PromotionPayload {
    code: string;
    name: string;
    description: string | null;
    discount_type: DiscountType;
    discount_value: string | null;
    course_id: number | null;
    starts_at: string | null;
    ends_at: string | null;
    max_uses: number | null;
    is_active: boolean;
}

export interface PromotionValidateParams {
    code: string;
    course_id: number;
    /** Y-m-d; defaults to today on the server. */
    date?: string | null;
}

/** GET /promotions/validate — always 200; amounts are null when invalid. */
export interface PromotionValidation {
    valid: boolean;
    reason: string | null;
    reason_code: string | null;
    promotion: Promotion | null;
    regular_fee: string;
    discount_amount: string | null;
    final_fee: string | null;
}
