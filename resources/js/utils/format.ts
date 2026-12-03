/**
 * Display formatting helpers (money, numbers, dates, labels).
 *
 * Money arrives from the API as decimal strings ("1250.00"). Formatting is done
 * on the string with BigInt so large amounts never suffer float rounding.
 */

export const APP_TIMEZONE = 'Asia/Dhaka';
export const DEFAULT_CURRENCY_SYMBOL = '৳';
export const EMPTY_VALUE = '—';

const MONTHS_SHORT = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
] as const;

export type NumericInput = string | number | bigint | null | undefined;

/** Parse a decimal into an integer scaled by 10^decimals (half-up rounding). */
export function toScaledInteger(
    value: NumericInput,
    decimals: number,
): bigint | null {
    if (value === null || value === undefined) {
        return null;
    }

    let text: string;
    if (typeof value === 'bigint') {
        text = value.toString();
    } else if (typeof value === 'number') {
        if (!Number.isFinite(value)) {
            return null;
        }
        text = value.toFixed(Math.min(20, decimals + 6));
    } else {
        text = value.trim().replace(/,/g, '');
    }

    const match = /^([+-])?(\d*)(?:\.(\d*))?$/.exec(text);
    if (!match || (match[2] === '' && (match[3] ?? '') === '')) {
        return null;
    }

    const negative = match[1] === '-';
    const integerPart = match[2] || '0';
    const fraction = match[3] ?? '';
    const kept = fraction.padEnd(decimals, '0').slice(0, decimals);
    const nextDigit = fraction.charAt(decimals);

    let scaled = BigInt(integerPart + kept);
    if (nextDigit !== '' && nextDigit >= '5') {
        scaled += 1n;
    }

    return negative && scaled !== 0n ? -scaled : scaled;
}

function groupThousands(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function formatScaled(scaled: bigint, decimals: number): string {
    const negative = scaled < 0n;
    const absolute = (negative ? -scaled : scaled)
        .toString()
        .padStart(decimals + 1, '0');
    const integerPart = decimals > 0 ? absolute.slice(0, -decimals) : absolute;
    const fraction = decimals > 0 ? absolute.slice(-decimals) : '';
    const body = groupThousands(integerPart) + (fraction ? `.${fraction}` : '');

    return negative ? `-${body}` : body;
}

export interface NumberFormatOptions {
    decimals?: number;
    fallback?: string;
}

/** 1234567.891 → "1,234,568" (decimals: 0) or "1,234,567.89" (decimals: 2). */
export function formatNumber(
    value: NumericInput,
    options: NumberFormatOptions = {},
): string {
    const decimals = options.decimals ?? 0;
    const scaled = toScaledInteger(value, decimals);

    return scaled === null
        ? (options.fallback ?? EMPTY_VALUE)
        : formatScaled(scaled, decimals);
}

export interface MoneyFormatOptions {
    /** Currency symbol; `false` omits it. Defaults to ৳. */
    symbol?: string | false;
    decimals?: number;
    /** Returned for null/empty/invalid input. */
    fallback?: string;
}

/** "1250.5" → "৳ 1,250.50"; "-20" → "-৳ 20.00". */
export function formatMoney(
    value: NumericInput,
    options: MoneyFormatOptions = {},
): string {
    const decimals = options.decimals ?? 2;
    const scaled =
        typeof value === 'string' && value.trim() === ''
            ? null
            : toScaledInteger(value, decimals);

    if (scaled === null) {
        return options.fallback ?? EMPTY_VALUE;
    }

    const symbol =
        options.symbol === false
            ? ''
            : `${options.symbol ?? DEFAULT_CURRENCY_SYMBOL} `;
    const negative = scaled < 0n;
    const body = formatScaled(negative ? -scaled : scaled, decimals);

    return `${negative ? '-' : ''}${symbol}${body}`;
}

/** Normalise user input to a 2-decimal money string ("1,250.5" → "1250.50"). */
export function normalizeMoneyInput(value: NumericInput): string | null {
    const scaled = toScaledInteger(value, 2);
    if (scaled === null) {
        return null;
    }
    const negative = scaled < 0n;
    const absolute = (negative ? -scaled : scaled).toString().padStart(3, '0');

    return `${negative ? '-' : ''}${absolute.slice(0, -2)}.${absolute.slice(-2)}`;
}

/** 12.5 → "12.5%". */
export function formatPercent(
    value: NumericInput,
    options: NumberFormatOptions = {},
): string {
    const formatted = formatNumber(value, {
        decimals: options.decimals ?? 1,
        fallback: '',
    });

    return formatted === ''
        ? (options.fallback ?? EMPTY_VALUE)
        : `${formatted}%`;
}

/** 1536 → "1.5 KB". */
export function formatFileSize(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || !Number.isFinite(bytes)) {
        return EMPTY_VALUE;
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    const units = ['KB', 'MB', 'GB', 'TB'];
    let size = bytes / 1024;
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit += 1;
    }

    return `${size >= 10 ? Math.round(size) : Math.round(size * 10) / 10} ${units[unit]}`;
}

/* ------------------------------------------------------------------ *
 * Dates
 * ------------------------------------------------------------------ */

const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;

/** A local calendar date as "YYYY-MM-DD" (never shifted through UTC). */
export function toDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** Parse "YYYY-MM-DD" as a local date, or any ISO-8601 datetime. */
export function parseDate(
    value: string | Date | null | undefined,
): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }
    const dateOnly = DATE_ONLY.exec(value);
    if (dateOnly) {
        const date = new Date(
            Number(dateOnly[1]),
            Number(dateOnly[2]) - 1,
            Number(dateOnly[3]),
        );
        return Number.isNaN(date.getTime()) ? null : date;
    }
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

interface ZonedParts {
    year: string;
    month: number;
    day: string;
    hour: string;
    minute: string;
    dayPeriod: string;
}

const zonedFormatter = new Intl.DateTimeFormat('en-US', {
    timeZone: APP_TIMEZONE,
    year: 'numeric',
    month: 'numeric',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
});

function zonedParts(date: Date): ZonedParts {
    const parts: Record<string, string> = {};
    for (const part of zonedFormatter.formatToParts(date)) {
        parts[part.type] = part.value;
    }

    return {
        year: parts.year ?? '',
        month: Number(parts.month ?? '1'),
        day: parts.day ?? '',
        hour: parts.hour ?? '',
        minute: parts.minute ?? '',
        dayPeriod: (parts.dayPeriod ?? '').toUpperCase(),
    };
}

/** "2026-12-01" → "01 Dec 2026". Datetimes are shown in Asia/Dhaka. */
export function formatDate(
    value: string | Date | null | undefined,
    fallback: string = EMPTY_VALUE,
): string {
    if (typeof value === 'string') {
        const dateOnly = DATE_ONLY.exec(value);
        if (dateOnly) {
            const month = MONTHS_SHORT[Number(dateOnly[2]) - 1];
            return month ? `${dateOnly[3]} ${month} ${dateOnly[1]}` : fallback;
        }
    }
    const date = parseDate(value);
    if (!date) {
        return fallback;
    }
    const parts = zonedParts(date);

    return `${parts.day} ${MONTHS_SHORT[parts.month - 1]} ${parts.year}`;
}

/** ISO datetime → "01 Dec 2026, 02:30 PM" (Asia/Dhaka). */
export function formatDateTime(
    value: string | Date | null | undefined,
    fallback: string = EMPTY_VALUE,
): string {
    const date = parseDate(value);
    if (!date) {
        return fallback;
    }
    const parts = zonedParts(date);

    return `${parts.day} ${MONTHS_SHORT[parts.month - 1]} ${parts.year}, ${parts.hour}:${parts.minute} ${parts.dayPeriod}`;
}

/** "14:30" / "14:30:00" → "02:30 PM"; ISO datetimes use Asia/Dhaka. */
export function formatTime(
    value: string | Date | null | undefined,
    fallback: string = EMPTY_VALUE,
): string {
    if (typeof value === 'string') {
        const time = /^(\d{1,2}):(\d{2})(?::\d{2})?$/.exec(value);
        if (time) {
            const hours = Number(time[1]);
            const period = hours >= 12 ? 'PM' : 'AM';
            const hour12 = hours % 12 === 0 ? 12 : hours % 12;
            return `${String(hour12).padStart(2, '0')}:${time[2]} ${period}`;
        }
    }
    const date = parseDate(value);
    if (!date) {
        return fallback;
    }
    const parts = zonedParts(date);

    return `${parts.hour}:${parts.minute} ${parts.dayPeriod}`;
}

const relativeFormatter = new Intl.RelativeTimeFormat('en', {
    numeric: 'auto',
});

/** "just now", "5 minutes ago", "yesterday", "in 3 days"; older than 30 days → date. */
export function formatRelativeTime(
    value: string | Date | null | undefined,
    now: Date = new Date(),
    fallback: string = EMPTY_VALUE,
): string {
    const date = parseDate(value);
    if (!date) {
        return fallback;
    }
    const seconds = Math.round((date.getTime() - now.getTime()) / 1000);
    const abs = Math.abs(seconds);

    if (abs < 45) {
        return 'just now';
    }
    if (abs < 3600) {
        return relativeFormatter.format(Math.round(seconds / 60), 'minute');
    }
    if (abs < 86400) {
        return relativeFormatter.format(Math.round(seconds / 3600), 'hour');
    }
    if (abs < 86400 * 30) {
        return relativeFormatter.format(Math.round(seconds / 86400), 'day');
    }

    return formatDate(date, fallback);
}

/* ------------------------------------------------------------------ *
 * Text
 * ------------------------------------------------------------------ */

const UPPERCASE_WORDS = new Set(['id', 'vat', 'pdf', 'ip', 'url', 'it', 'hr']);

/** "partially_paid" → "Partially Paid"; "bank-transfer" → "Bank Transfer". */
export function humanize(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    return value
        .replace(/([a-z\d])([A-Z])/g, '$1 $2')
        .split(/[\s_\-.]+/)
        .filter(Boolean)
        .map((word) => {
            const lower = word.toLowerCase();
            if (UPPERCASE_WORDS.has(lower)) {
                return lower.toUpperCase();
            }
            return lower.charAt(0).toUpperCase() + lower.slice(1);
        })
        .join(' ');
}

/** "Musharof Chowdhury" → "MC". */
export function initials(name: string | null | undefined): string {
    if (!name) {
        return '?';
    }
    const words = name.trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) {
        return '?';
    }
    const first = words[0]?.charAt(0) ?? '';
    const last =
        words.length > 1 ? (words[words.length - 1]?.charAt(0) ?? '') : '';

    return (first + last).toUpperCase();
}

/** "1 student" / "3 students". */
export function pluralize(
    count: number,
    singular: string,
    plural?: string,
): string {
    return `${formatNumber(count)} ${count === 1 ? singular : (plural ?? `${singular}s`)}`;
}
