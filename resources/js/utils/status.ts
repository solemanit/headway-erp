/**
 * Status → colour tone map covering every status-like enum in ARCHITECTURE §6.4
 * (plus user/login/reminder statuses). Shared by StatusBadge and any widget that
 * needs consistent status colours.
 */

export type StatusTone =
    | 'success'
    | 'warning'
    | 'error'
    | 'info'
    | 'gray'
    | 'brand';

export const STATUS_TONES: Readonly<Record<string, StatusTone>> = {
    // Generic / users / courses / students / periods
    active: 'success',
    enabled: 'success',
    yes: 'success',
    true: 'success',
    inactive: 'gray',
    disabled: 'gray',
    no: 'gray',
    false: 'gray',
    draft: 'gray',
    archived: 'gray',
    suspended: 'error',
    graduated: 'brand',
    open: 'success',
    closed: 'gray',

    // Login activity
    success: 'success',
    failed: 'error',
    blocked: 'error',
    logout: 'gray',

    // Employment
    on_leave: 'warning',
    resigned: 'gray',
    terminated: 'error',

    // Discounts / approvals
    not_required: 'gray',
    pending: 'warning',
    pending_approval: 'warning',
    approved: 'success',
    rejected: 'error',

    // Batches
    upcoming: 'info',
    running: 'success',
    completed: 'success',
    cancelled: 'error',

    // Enrollments
    transferred: 'info',

    // Invoices / installments / payments / expenses
    unpaid: 'error',
    partially_paid: 'warning',
    paid: 'success',
    overdue: 'error',
    voided: 'error',

    // Accounting
    posted: 'success',
    reversed: 'warning',

    // Attendance
    present: 'success',
    absent: 'error',
    late: 'warning',
    excused: 'info',
    half_day: 'warning',
    leave: 'info',
    holiday: 'gray',

    // Payment reminders
    manual: 'gray',
    sent: 'success',
    skipped: 'gray',

    // Notification levels
    info: 'info',
    warning: 'warning',
    error: 'error',
};

/** Tone for a status value; unknown statuses are neutral gray. */
export function statusTone(
    status: string | number | boolean | null | undefined,
): StatusTone {
    if (status === null || status === undefined || status === '') {
        return 'gray';
    }

    return STATUS_TONES[String(status).toLowerCase()] ?? 'gray';
}
