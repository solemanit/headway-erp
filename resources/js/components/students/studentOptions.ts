import type { Gender, StudentStatus } from '@/types/students';

/** StudentStatus enum (app/Enums/StudentStatus.php). */
export const STUDENT_STATUS_OPTIONS: ReadonlyArray<{
    value: StudentStatus;
    label: string;
}> = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'graduated', label: 'Graduated' },
];

/** Gender enum (app/Enums/Gender.php). */
export const GENDER_OPTIONS: ReadonlyArray<{ value: Gender; label: string }> = [
    { value: 'male', label: 'Male' },
    { value: 'female', label: 'Female' },
    { value: 'other', label: 'Other' },
];

/** filter[has_due] values. */
export const HAS_DUE_OPTIONS = [
    { value: '1', label: 'With dues' },
    { value: '0', label: 'No dues' },
] as const;

/** Statuses that need a recorded reason (ChangeStudentStatusRequest). */
export const REASON_REQUIRED_STATUSES: readonly StudentStatus[] = [
    'suspended',
    'inactive',
];

export function statusRequiresReason(
    status: string | null | undefined,
): boolean {
    return (
        typeof status === 'string' &&
        (REASON_REQUIRED_STATUSES as readonly string[]).includes(status)
    );
}

/** Help text shown under each status in the change-status dialog. */
export const STATUS_DESCRIPTIONS: Readonly<Record<StudentStatus, string>> = {
    active: 'Can be enrolled in courses and appears in student pickers.',
    inactive:
        'Left the institute or stopped attending. Cannot be enrolled until reactivated.',
    suspended:
        'Temporarily barred, e.g. for a disciplinary or payment issue. Cannot be enrolled.',
    graduated: 'Completed their studies. Cannot be enrolled in new courses.',
};

/** Human label for a matched_on field of a duplicate match. */
export const MATCH_FIELD_LABELS: Readonly<Record<string, string>> = {
    phone: 'Phone',
    email: 'Email',
    name: 'Name',
};

/**
 * Display-only check that a 2-decimal money string is above zero (e.g. to
 * colour a due amount red). Never used for financial calculations.
 */
export function isPositiveAmount(value: string | null | undefined): boolean {
    if (value === null || value === undefined) {
        return false;
    }
    const amount = Number.parseFloat(value);

    return Number.isFinite(amount) && amount > 0;
}
