import type { StatusTone } from '@/utils/status';
import { humanize } from '@/utils/format';

/**
 * Suggestions for the audit-log filters. The API filters `event` exactly and
 * `auditable_type` by short model name; both inputs also accept free text,
 * because modules add new business events over time.
 */

/** Automatic CRUD events (App\Models\Concerns\Auditable). */
const CRUD_EVENTS = [
    'created',
    'updated',
    'soft_deleted',
    'deleted',
    'restored',
];

/** Business events logged explicitly (ARCHITECTURE §3.11 and the modules). */
const BUSINESS_EVENTS = [
    'auth.login',
    'auth.password_changed',
    'auth.password_reset',
    'user.activated',
    'user.deactivated',
    'user.roles_updated',
    'user.password_reset',
    'role.created',
    'role.updated',
    'role.deleted',
    'role.permissions_updated',
    'settings.updated',
    'student.duplicate_confirmed',
    'student.photo_updated',
    'student.photo_removed',
    'course.duplicated',
    'course.modules_reordered',
    'course_document.replaced',
    'course_document.deleted',
    'enrollment.cancelled',
    'enrollment.transferred',
    'invoice.cancelled',
    'invoice.adjusted',
    'payment.voided',
    'expense.approved',
    'expense.rejected',
    'expense.paid',
    'expense.cancelled',
    'journal.posted',
    'journal.reversed',
    'accounting_period.generated',
    'accounting_period.closed',
    'accounting_period.reopened',
];

export function eventLabel(event: string): string {
    return humanize(event.replace(/\./g, ' '));
}

export const AUDIT_EVENT_OPTIONS = [...CRUD_EVENTS, ...BUSINESS_EVENTS].map(
    (event) => ({
        value: event,
        label: eventLabel(event),
        description: event,
    }),
);

/**
 * Auditable models (short names accepted by filter[auditable_type]).
 * Roles are Spatie models and cannot be matched by this filter yet.
 */
const SUBJECT_TYPES = [
    'Account',
    'AccountingPeriod',
    'Batch',
    'Course',
    'CourseCategory',
    'CourseDocument',
    'CourseModule',
    'Department',
    'Designation',
    'Employee',
    'EmployeeAttendance',
    'Enrollment',
    'Expense',
    'ExpenseCategory',
    'Installment',
    'Invoice',
    'InvoiceAdjustment',
    'JournalEntry',
    'JournalLine',
    'Payment',
    'PaymentAllocation',
    'Promotion',
    'Student',
    'StudentAttendance',
    'User',
];

export function subjectTypeLabel(type: string): string {
    return humanize(type);
}

export const AUDIT_SUBJECT_OPTIONS = SUBJECT_TYPES.map((type) => ({
    value: type,
    label: subjectTypeLabel(type),
}));

const SUCCESS_VERBS = new Set([
    'created',
    'restored',
    'activated',
    'approved',
    'posted',
    'paid',
    'generated',
    'reopened',
    'login',
    'duplicated',
]);
const INFO_VERBS = new Set([
    'updated',
    'roles_updated',
    'permissions_updated',
    'adjusted',
    'replaced',
    'modules_reordered',
    'photo_updated',
    'transferred',
    'duplicate_confirmed',
]);
const WARNING_VERBS = new Set([
    'password_changed',
    'password_reset',
    'reversed',
    'closed',
    'deactivated',
    'photo_removed',
]);
const ERROR_VERBS = new Set([
    'deleted',
    'soft_deleted',
    'cancelled',
    'voided',
    'rejected',
]);

/** Badge colour from the event's verb ("invoice.cancelled" → cancelled → error). */
export function auditEventTone(event: string): StatusTone {
    const verb = event.includes('.')
        ? event.slice(event.lastIndexOf('.') + 1)
        : event;
    if (SUCCESS_VERBS.has(verb)) return 'success';
    if (INFO_VERBS.has(verb)) return 'info';
    if (WARNING_VERBS.has(verb)) return 'warning';
    if (ERROR_VERBS.has(verb)) return 'error';
    return 'gray';
}

export interface SuggestionOption {
    value: string;
    label: string;
    description?: string;
    [key: string]: unknown;
}

/**
 * Options for a free-text suggestion box: curated matches for `term`, plus the
 * raw term (when it is not already an option) and the current value (so a
 * value restored from the URL still has a label).
 */
export function suggestionOptions(
    options: readonly SuggestionOption[],
    term: string,
    current: string | null | undefined,
    limit = 50,
): SuggestionOption[] {
    const needle = term.trim().toLowerCase();
    const result = (
        needle === ''
            ? [...options]
            : options.filter(
                  (option) =>
                      option.label.toLowerCase().includes(needle) ||
                      option.value.toLowerCase().includes(needle),
              )
    ).slice(0, limit);

    const raw = term.trim();
    if (raw !== '' && !options.some((option) => option.value === raw)) {
        result.push({
            value: raw,
            label: `Use “${raw}”`,
            description: 'Exact value',
        });
    }
    // Keep the current value selectable and labelled.
    if (current && !result.some((option) => option.value === current)) {
        result.push(
            options.find((option) => option.value === current) ?? {
                value: current,
                label: current,
            },
        );
    }

    return result;
}
