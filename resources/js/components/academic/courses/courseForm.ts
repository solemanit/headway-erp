import type {
    Course,
    CoursePayload,
    CourseStatus,
    DurationUnit,
} from '@/types/academic';

/** Editable state of the full-page course form. */
export interface CourseFormState {
    code: string;
    name: string;
    course_category_id: number | string | null;
    description: string;
    duration: number | null;
    duration_unit: DurationUnit;
    /** 2-decimal string from FormMoney ("30000.50"). */
    regular_fee: string | null;
    is_discount_eligible: boolean;
    start_date: string | null;
    end_date: string | null;
    instructor_id: number | string | null;
    coordinator_id: number | string | null;
    /** Create only. */
    status: CourseStatus;
    /** FileUploader model: at most one new image. */
    thumbnail: File[];
    /** Edit only: drop the current thumbnail. */
    remove_thumbnail: boolean;
}

export type CourseFormMode = 'create' | 'update';

/** Accepted thumbnail types (FileRules::image()). */
export const THUMBNAIL_ACCEPT = '.jpg,.jpeg,.png,.webp';
/** Default image_max_size_mb setting. */
export const THUMBNAIL_MAX_MB = 2;

/** Defaults for a new course: a 3-month, discount-eligible draft. */
export function emptyCourseForm(): CourseFormState {
    return {
        code: '',
        name: '',
        course_category_id: null,
        description: '',
        duration: 3,
        duration_unit: 'months',
        regular_fee: null,
        is_discount_eligible: true,
        start_date: null,
        end_date: null,
        instructor_id: null,
        coordinator_id: null,
        status: 'draft',
        thumbnail: [],
        remove_thumbnail: false,
    };
}

/** Form state for editing an existing course. */
export function courseToForm(course: Course): CourseFormState {
    return {
        code: course.code,
        name: course.name,
        course_category_id: course.course_category_id,
        description: course.description ?? '',
        duration: course.duration,
        duration_unit: course.duration_unit,
        regular_fee: course.regular_fee,
        is_discount_eligible: course.is_discount_eligible,
        start_date: course.start_date,
        end_date: course.end_date,
        instructor_id: course.instructor_id,
        coordinator_id: course.coordinator_id,
        status: course.status,
        thumbnail: [],
        remove_thumbnail: false,
    };
}

/** Select values may arrive as numbers or numeric strings; anything else is null. */
export function toId(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const id = typeof value === 'number' ? value : Number(value);

    return Number.isInteger(id) && id > 0 ? id : null;
}

function blankToNull(value: string | null | undefined): string | null {
    const trimmed = (value ?? '').trim();
    return trimmed === '' ? null : trimmed;
}

/**
 * API payload for POST /courses ("create") or PUT /courses/{id} ("update").
 * The code is upper-cased like the API does, status is only sent on create
 * and `remove_thumbnail` only on update when no new image replaces it.
 */
export function buildCoursePayload(
    form: CourseFormState,
    mode: CourseFormMode,
): CoursePayload {
    const thumbnail = form.thumbnail[0] ?? null;
    const payload: CoursePayload = {
        code: form.code.trim().toUpperCase(),
        name: form.name.trim().replace(/\s+/g, ' '),
        course_category_id: toId(form.course_category_id),
        description: blankToNull(form.description),
        duration: form.duration,
        duration_unit: form.duration_unit,
        regular_fee: blankToNull(form.regular_fee),
        is_discount_eligible: form.is_discount_eligible,
        start_date: blankToNull(form.start_date),
        end_date: blankToNull(form.end_date),
        instructor_id: toId(form.instructor_id),
        coordinator_id: toId(form.coordinator_id),
        thumbnail,
    };

    if (mode === 'create') {
        payload.status = form.status;
    } else {
        payload.remove_thumbnail = thumbnail === null && form.remove_thumbnail;
    }

    return payload;
}
