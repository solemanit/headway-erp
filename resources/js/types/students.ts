/**
 * Students module types — mirror app/Http/Resources/V1/Students/* exactly.
 * Money is always a 2-decimal string ("1250.00"); dates are "Y-m-d";
 * datetimes are ISO-8601 strings.
 */

export type StudentStatus = 'active' | 'inactive' | 'suspended' | 'graduated';

export type Gender = 'male' | 'female' | 'other';

/** UI hints computed by StudentResource::abilities() for the signed-in user. */
export interface StudentAbilities {
    edit: boolean;
    change_status: boolean;
    /** False while the student has any enrollment (deactivate instead). */
    delete: boolean;
    print: boolean;
    view_enrollments: boolean;
    view_invoices: boolean;
    view_payments: boolean;
    /** Active student and the user holds enrollments.create. */
    enroll: boolean;
}

/** Financial/enrollment summary on the detail resource (`withSummary`). */
export interface StudentSummary {
    enrollments_count: number;
    active_enrollments_count: number;
    total_billed: string;
    total_paid: string;
    total_due: string;
}

export interface StudentUserSummary {
    id: number;
    name: string;
}

/** StudentResource (fields present on every response). */
export interface Student {
    id: number;
    student_code: string;
    name: string;
    father_name: string | null;
    mother_name: string | null;
    phone: string;
    alt_phone: string | null;
    email: string | null;
    gender: Gender;
    gender_label: string;
    date_of_birth: string | null;
    age: number | null;
    present_address: string | null;
    permanent_address: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    emergency_contact_relation: string | null;
    registration_date: string;
    status: StudentStatus;
    status_label: string;
    notes: string | null;
    /** Authorized, cache-busted photo endpoint URL, or null. */
    photo_url: string | null;
    created_at: string | null;
    updated_at: string | null;
    /** List rows only (query aggregates). */
    enrollments_count?: number;
    active_enrollments_count?: number;
    total_due?: string;
    /** Detail responses only. */
    summary?: StudentSummary;
    created_by?: StudentUserSummary | null;
    updated_by?: StudentUserSummary | null;
    can?: StudentAbilities;
}

/** A row of GET /students (aggregates and abilities always present). */
export interface StudentListItem extends Student {
    enrollments_count: number;
    active_enrollments_count: number;
    total_due: string;
    can: StudentAbilities;
}

/** GET /students/{id}, POST/PUT /students, POST /students/{id}/status|photo. */
export interface StudentProfile extends Student {
    summary: StudentSummary;
    created_by: StudentUserSummary | null;
    updated_by: StudentUserSummary | null;
    can: StudentAbilities;
}

/** GET /students/options — "HIT-2026-00001 · Name · 01XXXXXXXXX". */
export interface StudentOption {
    id: number;
    label: string;
    student_code: string;
    name: string;
    phone: string;
    email: string | null;
}

export type StudentMatchField = 'phone' | 'email' | 'name';

/** StudentMatchResource — a possible duplicate. */
export interface StudentMatch {
    id: number;
    student_code: string;
    name: string;
    father_name: string | null;
    phone: string;
    email: string | null;
    status: StudentStatus;
    status_label: string;
    registration_date: string;
    photo_url: string | null;
    matched_on: StudentMatchField[];
    /** Same name and phone: registration needs confirm_duplicate. */
    is_strong: boolean;
}

/** GET /students/check-duplicate */
export interface StudentDuplicateCheck {
    has_matches: boolean;
    requires_confirmation: boolean;
    matches: StudentMatch[];
}

/** Query of GET /students/check-duplicate (phone or email required). */
export interface StudentDuplicateCheckParams {
    phone?: string;
    email?: string;
    name?: string;
    exclude_id?: number;
}

/** Body of a 422 `possible_duplicate` response (matches at the top level). */
export interface PossibleDuplicateBody {
    success: false;
    message: string;
    code: 'possible_duplicate';
    errors?: Record<string, string[]>;
    matches: StudentMatch[];
}

/** Profile fields shared by POST and PUT /students. */
export interface StudentProfileFields {
    name: string;
    father_name: string;
    mother_name: string;
    phone: string;
    alt_phone: string | null;
    email: string | null;
    /** Required by the API; null lets the server report the missing field. */
    gender: Gender | null;
    date_of_birth: string | null;
    present_address: string | null;
    permanent_address: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    emergency_contact_relation: string | null;
    /** Blank = today (create) / keep the current date (update). */
    registration_date: string | null;
    notes: string | null;
}

/** POST /students (JSON, or multipart when `photo` is a File). */
export interface CreateStudentPayload extends StudentProfileFields {
    status?: StudentStatus | null;
    photo?: File;
    confirm_duplicate?: boolean;
}

/** PUT /students/{id} (multipart clients POST with _method=PUT). */
export interface UpdateStudentPayload extends StudentProfileFields {
    photo?: File;
    /** Delete the current photo (never together with `photo`). */
    remove_photo?: boolean;
    confirm_duplicate?: boolean;
}

/** POST /students/{id}/status */
export interface ChangeStudentStatusPayload {
    status: StudentStatus;
    /** Required for suspended / inactive. */
    reason?: string | null;
}

/* ------------------------------------------------------------------ *
 * History tabs (StudentHistoryController)
 * ------------------------------------------------------------------ */

export interface StudentRef {
    id: number;
    code: string;
    name: string;
}

/** StudentEnrollmentResource */
export interface StudentEnrollment {
    id: number;
    enrollment_no: string;
    enrollment_date: string;
    course: StudentRef | null;
    batch: StudentRef | null;
    regular_fee: string;
    discount_type: string;
    discount_type_label: string;
    discount_amount: string;
    final_fee: string;
    payment_plan: string;
    payment_plan_label: string;
    status: string;
    status_label: string;
    /** Null while no invoice exists (e.g. discount awaiting approval). */
    invoice: {
        id: number;
        invoice_no: string;
        total_amount: string;
        paid_amount: string;
        balance_due: string;
        status: string;
        status_label: string;
    } | null;
}

/** StudentInvoiceResource */
export interface StudentInvoice {
    id: number;
    invoice_no: string;
    invoice_date: string;
    due_date: string | null;
    enrollment: { id: number; enrollment_no: string } | null;
    course: StudentRef | null;
    total_amount: string;
    paid_amount: string;
    balance_due: string;
    status: string;
    status_label: string;
    is_overdue: boolean;
}

/** StudentPaymentResource */
export interface StudentPayment {
    id: number;
    receipt_no: string;
    transaction_ref: string;
    payment_date: string;
    amount: string;
    payment_method: string;
    payment_method_label: string;
    method_reference: string | null;
    /** "completed" or "voided" (PaymentStatus). */
    status: string;
    status_label: string;
    invoice?: { id: number; invoice_no: string } | null;
    course?: StudentRef | null;
    voided_at: string | null;
    void_reason: string | null;
}

/** Option from GET /courses/options (used by the list's course filter). */
export interface StudentCourseOption {
    id: number;
    label: string;
    code: string;
    name: string;
}
