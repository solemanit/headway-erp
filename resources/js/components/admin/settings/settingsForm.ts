import type { ValidationErrors } from '@/api/types';
import { stableStringify } from '../json';
import type {
    SettingItem,
    SettingType,
    SettingValue,
    SettingsUpdatePayload,
} from '@/types/settings';

/**
 * Settings screen logic (GET /settings → per-tab forms → PUT /settings with
 * only the changed keys). Definitions, types and validation live in
 * config/erp.php; this file adds presentation hints per known key.
 */

/* ------------------------------------------------------------------ *
 * Reference lists
 * ------------------------------------------------------------------ */

/** PaymentMethod enum (ARCHITECTURE §6.4) — keys of `payment_method_accounts`. */
export const PAYMENT_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'bkash', label: 'bKash' },
    { value: 'nagad', label: 'Nagad' },
    { value: 'bank_transfer', label: 'Bank Transfer' },
    { value: 'card', label: 'Card' },
    { value: 'other', label: 'Other' },
] as const;

export type PaymentMethodKey = (typeof PAYMENT_METHODS)[number]['value'];

/** The only document types the API accepts (§3.9), in display order. */
export const DOCUMENT_TYPES = [
    { value: 'pdf', label: 'PDF', description: 'Adobe PDF (.pdf)' },
    { value: 'doc', label: 'DOC', description: 'Word 97–2003 (.doc)' },
    { value: 'docx', label: 'DOCX', description: 'Word document (.docx)' },
    { value: 'ppt', label: 'PPT', description: 'PowerPoint 97–2003 (.ppt)' },
    { value: 'pptx', label: 'PPTX', description: 'PowerPoint (.pptx)' },
    { value: 'xls', label: 'XLS', description: 'Excel 97–2003 (.xls)' },
    { value: 'xlsx', label: 'XLSX', description: 'Excel workbook (.xlsx)' },
    { value: 'zip', label: 'ZIP', description: 'ZIP archive (.zip)' },
] as const;

/** Keep a document-type selection in the canonical safe-list order. */
export function sortDocumentTypes(values: readonly string[]): string[] {
    const order: string[] = DOCUMENT_TYPES.map((type) => type.value);
    return [...new Set(values)]
        .filter((value) => order.includes(value))
        .sort((a, b) => order.indexOf(a) - order.indexOf(b));
}

export const GROUP_DESCRIPTIONS: Record<string, string> = {
    general:
        'Institute identity and contact details shown on the app, receipts and PDFs.',
    localization: 'Currency, timezone and how dates are displayed.',
    numbering:
        'Prefixes for generated document numbers. Changes apply to numbers generated from now on.',
    finance:
        'Fiscal year, discount approval, invoice defaults and the ledger account used for each payment method.',
    tax: 'Tax applied to new invoices.',
    documents:
        'Upload limits and the file types accepted for course documents.',
    notifications: 'Installment reminders and student e-mails.',
};

/* ------------------------------------------------------------------ *
 * Field presentation
 * ------------------------------------------------------------------ */

export type SettingControl =
    | 'text'
    | 'textarea'
    | 'email'
    | 'url'
    | 'tel'
    | 'select'
    | 'timezone'
    | 'number'
    | 'decimal'
    | 'switch'
    | 'payment-accounts'
    | 'document-types'
    | 'logo'
    | 'file'
    | 'json';

export interface SettingFieldConfig {
    control?: SettingControl;
    hint?: string;
    placeholder?: string;
    maxlength?: number;
    min?: number;
    max?: number;
    suffix?: string;
    /** Occupies the whole row of the two-column grid. */
    full?: boolean;
    required?: boolean;
}

const PREFIX: SettingFieldConfig = {
    maxlength: 10,
    required: true,
    hint: 'Letters and digits only.',
};

export const SETTING_FIELDS: Record<string, SettingFieldConfig> = {
    institute_name: {
        maxlength: 150,
        required: true,
        hint: 'Shown in the sidebar, on the sign-in page and on printed documents.',
    },
    institute_tagline: { maxlength: 255 },
    address: { control: 'textarea', maxlength: 500, full: true },
    phone: { control: 'tel', maxlength: 30, placeholder: '+880 1XXX-XXXXXX' },
    email: {
        control: 'email',
        maxlength: 255,
        placeholder: 'info@example.com',
    },
    website: {
        control: 'url',
        maxlength: 255,
        placeholder: 'https://example.com',
    },
    logo_path: { control: 'logo', full: true },

    currency_code: {
        maxlength: 3,
        required: true,
        hint: 'Three-letter ISO 4217 code, e.g. BDT.',
    },
    currency_symbol: { maxlength: 10, required: true },
    timezone: { control: 'timezone', required: true },
    date_format: { required: true },

    student_id_prefix: PREFIX,
    invoice_prefix: PREFIX,
    receipt_prefix: PREFIX,
    enrollment_prefix: PREFIX,
    expense_prefix: PREFIX,
    employee_prefix: PREFIX,

    financial_year_start_month: {
        required: true,
        hint: 'Used for fiscal-year labels and the "This fiscal year" filters.',
    },
    max_discount_without_approval_percent: {
        control: 'decimal',
        suffix: '%',
        min: 0,
        max: 100,
        required: true,
        hint: 'Larger discounts need approval by a user with enrollments.approve.',
    },
    invoice_due_days: {
        control: 'number',
        suffix: 'days',
        min: 0,
        max: 365,
        required: true,
        hint: 'Due date of full-payment invoices, counted from the invoice date.',
    },
    default_installment_count: {
        control: 'number',
        min: 2,
        max: 24,
        required: true,
        hint: 'Suggested number of monthly installments (2–24).',
    },
    payment_method_accounts: { control: 'payment-accounts', full: true },
    invoice_terms: { control: 'textarea', maxlength: 2000, full: true },
    receipt_note: { control: 'textarea', maxlength: 1000, full: true },

    tax_enabled: { full: true },
    tax_label: { maxlength: 30, required: true, placeholder: 'VAT' },
    tax_rate: {
        control: 'decimal',
        suffix: '%',
        min: 0,
        max: 100,
        required: true,
    },
    tax_registration_no: { maxlength: 50 },

    document_max_size_mb: {
        control: 'number',
        suffix: 'MB',
        min: 1,
        max: 100,
        required: true,
    },
    allowed_document_types: { control: 'document-types', full: true },
    image_max_size_mb: {
        control: 'number',
        suffix: 'MB',
        min: 1,
        max: 20,
        required: true,
        hint: 'Applies to photos, avatars and the institute logo.',
    },

    reminder_days_before: {
        control: 'number',
        suffix: 'days',
        min: 0,
        max: 30,
        required: true,
        hint: 'Send the upcoming-installment reminder this many days before the due date.',
    },
    overdue_reminder_interval_days: {
        control: 'number',
        suffix: 'days',
        min: 1,
        max: 90,
        required: true,
        hint: 'Repeat overdue reminders at this interval.',
    },
    send_student_emails: { full: true },
};

const SWITCH_DESCRIPTIONS: Record<string, string> = {
    tax_enabled: 'Add tax to new invoices using the rate below.',
    send_student_emails:
        'E-mail students their payment receipts and installment reminders.',
};

export function switchDescription(key: string): string | undefined {
    return SWITCH_DESCRIPTIONS[key];
}

export function fieldConfig(key: string): SettingFieldConfig {
    return SETTING_FIELDS[key] ?? {};
}

/** Control used to render a setting: known-key hint first, then by type/options. */
export function resolveControl(
    item: Pick<SettingItem, 'key' | 'type' | 'options'>,
): SettingControl {
    const configured = SETTING_FIELDS[item.key]?.control;
    if (configured) {
        return configured;
    }
    const hasOptions = Array.isArray(item.options) && item.options.length > 0;
    switch (item.type) {
        case 'boolean':
            return 'switch';
        case 'integer':
            return hasOptions ? 'select' : 'number';
        case 'decimal':
            return 'decimal';
        case 'json':
            return 'json';
        case 'file':
            return 'file';
        default:
            return hasOptions ? 'select' : 'text';
    }
}

/** File settings are uploaded/removed through their own endpoints, never through the form. */
export function isFormSetting(item: Pick<SettingItem, 'type'>): boolean {
    return item.type !== 'file';
}

/** "HIT" → "HIT-2026-00001" (ARCHITECTURE §3.10). */
export function numberPreview(
    key: string,
    prefix: string,
    year: number = new Date().getFullYear(),
): string | null {
    const value = prefix.trim() === '' ? '…' : prefix.trim();
    switch (key) {
        case 'student_id_prefix':
        case 'enrollment_prefix':
        case 'expense_prefix':
            return `${value}-${year}-00001`;
        case 'invoice_prefix':
        case 'receipt_prefix':
            return `${value}-${year}-000001`;
        case 'employee_prefix':
            return `${value}-0001`;
        default:
            return null;
    }
}

export { stableStringify };

/* ------------------------------------------------------------------ *
 * Values, change detection and payloads
 * ------------------------------------------------------------------ */

function cloneValue<T>(value: T): T {
    return value === null || value === undefined || typeof value !== 'object'
        ? value
        : (JSON.parse(JSON.stringify(value)) as T);
}

function asText(value: SettingValue | undefined): string {
    if (value === null || value === undefined) {
        return '';
    }
    if (typeof value === 'string') {
        return value.trim();
    }
    if (typeof value === 'number' || typeof value === 'boolean') {
        return String(value);
    }

    return stableStringify(value);
}

function asNumber(value: SettingValue | undefined): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const parsed = typeof value === 'number' ? value : Number(asText(value));

    return Number.isFinite(parsed) ? parsed : Number.NaN;
}

/**
 * Value as sent in PUT /settings: trimmed strings (empty → null, matching
 * Laravel's ConvertEmptyStringsToNull), numbers for integers, decimal strings.
 */
export function normalizeSettingValue(
    type: SettingType,
    value: SettingValue | undefined,
): SettingValue {
    switch (type) {
        case 'string':
        case 'decimal': {
            const text = asText(value);
            return text === '' ? null : text;
        }
        case 'integer': {
            if (value === null || value === undefined || value === '') {
                return null;
            }
            if (typeof value === 'number') {
                return value;
            }
            const text = asText(value);
            return /^-?\d+$/.test(text) ? Number(text) : text;
        }
        case 'boolean':
            return value === null || value === undefined ? null : !!value;
        default:
            return cloneValue(value ?? null);
    }
}

/** Equality used for the dirty state: "20" equals "20.00", " HIT " equals "HIT", object key order is ignored. */
export function settingValuesEqual(
    type: SettingType,
    a: SettingValue | undefined,
    b: SettingValue | undefined,
): boolean {
    switch (type) {
        case 'string':
            return asText(a) === asText(b);
        case 'integer':
        case 'decimal': {
            const left = asNumber(a);
            const right = asNumber(b);
            if (left === null || right === null) {
                return left === right;
            }
            if (Number.isNaN(left) || Number.isNaN(right)) {
                return asText(a) === asText(b);
            }
            return left === right;
        }
        case 'boolean':
            return (
                (a === null || a === undefined ? null : !!a) ===
                (b === null || b === undefined ? null : !!b)
            );
        default:
            return stableStringify(a ?? null) === stableStringify(b ?? null);
    }
}

export type SettingDraft = Record<string, SettingValue>;

/** Editable copy of a group's values (file settings excluded). */
export function draftFromItems(items: readonly SettingItem[]): SettingDraft {
    const draft: SettingDraft = {};
    for (const item of items) {
        if (isFormSetting(item)) {
            draft[item.key] = cloneValue(item.value);
        }
    }

    return draft;
}

/** Keys whose draft value differs from the stored value. */
export function changedSettingKeys(
    items: readonly SettingItem[],
    draft: SettingDraft,
): string[] {
    return items
        .filter(
            (item) =>
                isFormSetting(item) &&
                Object.prototype.hasOwnProperty.call(draft, item.key) &&
                !settingValuesEqual(item.type, item.value, draft[item.key]),
        )
        .map((item) => item.key);
}

/** PUT /settings body: only the changed keys, normalised per type. */
export function buildSettingsPayload(
    items: readonly SettingItem[],
    draft: SettingDraft,
): SettingsUpdatePayload {
    const changed = new Set(changedSettingKeys(items, draft));
    const payload: SettingsUpdatePayload = {};
    for (const item of items) {
        if (changed.has(item.key)) {
            payload[item.key] = normalizeSettingValue(
                item.type,
                draft[item.key],
            );
        }
    }

    return payload;
}

/**
 * After a save, take the server's values: untouched (or just-saved) keys
 * follow the server, keys still being edited keep their draft.
 */
export function mergeServerValues(
    previous: readonly SettingItem[],
    next: readonly SettingItem[],
    draft: SettingDraft,
    savedKeys: readonly string[] = [],
): SettingDraft {
    const before = new Map(previous.map((item) => [item.key, item]));
    const merged: SettingDraft = { ...draft };
    for (const item of next) {
        if (!isFormSetting(item)) {
            continue;
        }
        const old = before.get(item.key);
        const untouched =
            !old ||
            !Object.prototype.hasOwnProperty.call(draft, item.key) ||
            settingValuesEqual(item.type, old.value, draft[item.key]);
        if (untouched || savedKeys.includes(item.key)) {
            merged[item.key] = cloneValue(item.value);
        }
    }

    return merged;
}

/* ------------------------------------------------------------------ *
 * Validation errors (422 keys → fields)
 * ------------------------------------------------------------------ */

/** Message for a setting: its own key, else the first nested one (`key.cash`, `key.0`). */
export function settingError(
    errors: ValidationErrors,
    key: string,
): string | undefined {
    const own = errors[key]?.[0];
    if (own) {
        return own;
    }
    const nested = Object.keys(errors).find((field) =>
        field.startsWith(`${key}.`),
    );

    return nested ? errors[nested]?.[0] : undefined;
}

/** Message for one entry of a json setting, e.g. `payment_method_accounts.cash`. */
export function nestedSettingError(
    errors: ValidationErrors,
    key: string,
    child: string | number,
): string | undefined {
    return errors[`${key}.${child}`]?.[0];
}

/** Errors that belong to none of the given keys (shown above the form). */
export function unmatchedErrors(
    errors: ValidationErrors,
    keys: readonly string[],
): string[] {
    return Object.entries(errors)
        .filter(
            ([field]) =>
                !keys.some(
                    (key) => field === key || field.startsWith(`${key}.`),
                ),
        )
        .map(([, messages]) => messages[0])
        .filter((message): message is string => !!message);
}
