import type {
    CreateStudentPayload,
    Gender,
    Student,
    StudentDuplicateCheckParams,
    StudentProfileFields,
    StudentStatus,
    UpdateStudentPayload,
} from '@/types/students';

/**
 * Registration / edit form state and payload building (pure functions so the
 * rules are unit-tested). Text inputs hold strings; blanks are sent as null.
 */
export interface StudentFormState {
    // Personal
    name: string;
    father_name: string;
    mother_name: string;
    gender: Gender | null;
    date_of_birth: string | null;
    // Contact
    phone: string;
    alt_phone: string;
    email: string;
    // Addresses
    present_address: string;
    permanent_address: string;
    /** "Same as present address" — the permanent address mirrors the present one. */
    same_address: boolean;
    // Emergency contact
    emergency_contact_name: string;
    emergency_contact_phone: string;
    emergency_contact_relation: string;
    // Registration
    registration_date: string | null;
    /** Only sent on registration (edits use POST /students/{id}/status). */
    status: StudentStatus;
    notes: string;
}

/** Field limits from StudentFormRequest. */
export const STUDENT_FIELD_LIMITS = {
    name: 150,
    phone: 30,
    email: 255,
    address: 500,
    relation: 50,
    notes: 2000,
} as const;

/** Defaults for a new registration (registration date = today, status active). */
export function emptyStudentForm(
    today: string | null = null,
): StudentFormState {
    return {
        name: '',
        father_name: '',
        mother_name: '',
        gender: null,
        date_of_birth: null,
        phone: '',
        alt_phone: '',
        email: '',
        present_address: '',
        permanent_address: '',
        same_address: false,
        emergency_contact_name: '',
        emergency_contact_phone: '',
        emergency_contact_relation: '',
        registration_date: today,
        status: 'active',
        notes: '',
    };
}

/** Form state for editing an existing student. */
export function studentToForm(student: Student): StudentFormState {
    const present = student.present_address ?? '';
    const permanent = student.permanent_address ?? '';

    return {
        name: student.name,
        father_name: student.father_name ?? '',
        mother_name: student.mother_name ?? '',
        gender: student.gender,
        date_of_birth: student.date_of_birth,
        phone: student.phone,
        alt_phone: student.alt_phone ?? '',
        email: student.email ?? '',
        present_address: present,
        permanent_address: permanent,
        same_address:
            present.trim() !== '' && present.trim() === permanent.trim(),
        emergency_contact_name: student.emergency_contact_name ?? '',
        emergency_contact_phone: student.emergency_contact_phone ?? '',
        emergency_contact_relation: student.emergency_contact_relation ?? '',
        registration_date: student.registration_date,
        status: student.status,
        notes: student.notes ?? '',
    };
}

/** Trimmed text, or null when blank. */
export function blankToNull(value: string | null | undefined): string | null {
    if (value === null || value === undefined) {
        return null;
    }
    const trimmed = value.trim();

    return trimmed === '' ? null : trimmed;
}

/** The permanent address to save: a copy of the present one when "same" is ticked. */
export function resolvedPermanentAddress(
    form: StudentFormState,
): string | null {
    return blankToNull(
        form.same_address ? form.present_address : form.permanent_address,
    );
}

/** Profile fields shared by registration and update. */
export function profileFields(form: StudentFormState): StudentProfileFields {
    return {
        name: form.name.trim(),
        father_name: form.father_name.trim(),
        mother_name: form.mother_name.trim(),
        phone: form.phone.trim(),
        alt_phone: blankToNull(form.alt_phone),
        email: blankToNull(form.email)?.toLowerCase() ?? null,
        gender: form.gender,
        date_of_birth: blankToNull(form.date_of_birth),
        present_address: blankToNull(form.present_address),
        permanent_address: resolvedPermanentAddress(form),
        emergency_contact_name: blankToNull(form.emergency_contact_name),
        emergency_contact_phone: blankToNull(form.emergency_contact_phone),
        emergency_contact_relation: blankToNull(
            form.emergency_contact_relation,
        ),
        registration_date: blankToNull(form.registration_date),
        notes: blankToNull(form.notes),
    };
}

export interface CreatePayloadOptions {
    /** New photo to upload with the registration (multipart). */
    photo?: File | null;
    /** The user confirmed a possible duplicate (confirm_duplicate=1). */
    confirmDuplicate?: boolean;
}

/** POST /students body. */
export function buildCreatePayload(
    form: StudentFormState,
    options: CreatePayloadOptions = {},
): CreateStudentPayload {
    const payload: CreateStudentPayload = {
        ...profileFields(form),
        status: form.status,
    };
    if (options.photo) {
        payload.photo = options.photo;
    }
    if (options.confirmDuplicate) {
        payload.confirm_duplicate = true;
    }

    return payload;
}

export interface UpdatePayloadOptions extends CreatePayloadOptions {
    /** Delete the current photo (ignored when a new photo is attached). */
    removePhoto?: boolean;
}

/** PUT /students/{id} body (status is never sent here). */
export function buildUpdatePayload(
    form: StudentFormState,
    options: UpdatePayloadOptions = {},
): UpdateStudentPayload {
    const payload: UpdateStudentPayload = profileFields(form);
    if (options.photo) {
        // A new photo replaces the old one; the API rejects photo + remove_photo.
        payload.photo = options.photo;
    } else if (options.removePhoto) {
        payload.remove_photo = true;
    }
    if (options.confirmDuplicate) {
        payload.confirm_duplicate = true;
    }

    return payload;
}

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/**
 * Query for GET /students/check-duplicate, or null when there is nothing worth
 * checking yet (needs a phone with ≥ 6 digits or a complete-looking email).
 */
export function duplicateCheckParams(
    form: Pick<StudentFormState, 'name' | 'phone' | 'email'>,
    excludeId?: number | null,
): StudentDuplicateCheckParams | null {
    const params: StudentDuplicateCheckParams = {};
    const phone = form.phone.trim();
    if (phone.replace(/\D/g, '').length >= 6) {
        params.phone = phone;
    }
    const email = form.email.trim().toLowerCase();
    if (EMAIL_PATTERN.test(email)) {
        params.email = email;
    }
    if (!params.phone && !params.email) {
        return null;
    }
    const name = form.name.trim();
    if (name !== '') {
        params.name = name;
    }
    if (excludeId) {
        params.exclude_id = excludeId;
    }

    return params;
}
