import type { Promotion, PromotionStatus } from '@/types/academic';
import { APP_TIMEZONE, formatDate, formatMoney } from '@/utils/format';
import type { StatusTone } from '@/utils/status';

export const PROMOTION_STATES: readonly PromotionStatus[] = [
    'active',
    'scheduled',
    'expired',
    'exhausted',
    'inactive',
];

export const PROMOTION_STATE_LABELS: Readonly<Record<PromotionStatus, string>> =
    {
        active: 'Active',
        scheduled: 'Scheduled',
        expired: 'Expired',
        exhausted: 'Exhausted',
        inactive: 'Inactive',
    };

export const PROMOTION_STATE_TONES: Readonly<
    Record<PromotionStatus, StatusTone>
> = {
    active: 'success',
    scheduled: 'info',
    expired: 'gray',
    exhausted: 'warning',
    inactive: 'gray',
};

/** One-line explanation of each state (badge tooltips). */
export const PROMOTION_STATE_HINTS: Readonly<Record<PromotionStatus, string>> =
    {
        active: 'Can be applied today.',
        scheduled: 'Not started yet.',
        expired: 'The end date has passed.',
        exhausted: 'The usage limit has been reached.',
        inactive: 'Switched off.',
    };

/** Today (Y-m-d) in the institute's timezone, which the API uses for promotion dates. */
export function todayInAppTimezone(now: Date = new Date()): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: APP_TIMEZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(now);
    const part = (type: Intl.DateTimeFormatPartTypes): string =>
        parts.find((item) => item.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}`;
}

type StateFields = Pick<
    Promotion,
    'is_active' | 'starts_at' | 'ends_at' | 'max_uses' | 'used_count'
>;

/**
 * PromotionResource::status() in the browser, checked in the same order:
 * inactive (switched off) → scheduled (not started) → expired (ended) →
 * exhausted (no uses left) → active. Dates are Y-m-d strings.
 */
export function derivePromotionState(
    promotion: StateFields,
    today: string = todayInAppTimezone(),
): PromotionStatus {
    if (!promotion.is_active) {
        return 'inactive';
    }
    if (promotion.starts_at !== null && promotion.starts_at > today) {
        return 'scheduled';
    }
    if (promotion.ends_at !== null && promotion.ends_at < today) {
        return 'expired';
    }
    if (
        promotion.max_uses !== null &&
        promotion.used_count >= promotion.max_uses
    ) {
        return 'exhausted';
    }

    return 'active';
}

function isPromotionStatus(value: unknown): value is PromotionStatus {
    return (
        typeof value === 'string' &&
        (PROMOTION_STATES as readonly string[]).includes(value)
    );
}

/** The API's status when it sent a known one, otherwise the derived state. */
export function promotionState(
    promotion: StateFields & { status?: string | null },
    today?: string,
): PromotionStatus {
    return isPromotionStatus(promotion.status)
        ? promotion.status
        : derivePromotionState(promotion, today);
}

/** "15.00" → "15", "12.50" → "12.5" (non-numeric input is returned unchanged). */
export function trimDecimal(value: string | number): string {
    const text = String(value).trim();
    if (!/^-?\d+(\.\d+)?$/.test(text) || !text.includes('.')) {
        return text;
    }

    return text.replace(/\.?0+$/, '');
}

/** "15%" for percentages, "৳ 500.00" for fixed amounts. */
export function formatDiscount(
    promotion: Pick<Promotion, 'discount_type' | 'discount_value'>,
    symbol?: string,
): string {
    return promotion.discount_type === 'percentage'
        ? `${trimDecimal(promotion.discount_value)}%`
        : formatMoney(promotion.discount_value, symbol ? { symbol } : {});
}

/** "01 Dec 2026 – 31 Jan 2027", "From …", "Until …" or "No time limit". */
export function formatValidity(
    promotion: Pick<Promotion, 'starts_at' | 'ends_at'>,
): string {
    const { starts_at: start, ends_at: end } = promotion;
    if (start && end) {
        return `${formatDate(start)} – ${formatDate(end)}`;
    }
    if (start) {
        return `From ${formatDate(start)}`;
    }
    if (end) {
        return `Until ${formatDate(end)}`;
    }

    return 'No time limit';
}

/** "used/max", e.g. "5/50"; unlimited codes show "5/∞". */
export function formatUsage(
    promotion: Pick<Promotion, 'used_count' | 'max_uses'>,
): string {
    return `${promotion.used_count}/${promotion.max_uses ?? '∞'}`;
}

/** Share of the usage limit already used (0–100), or null when unlimited. */
export function usagePercent(
    promotion: Pick<Promotion, 'used_count' | 'max_uses'>,
): number | null {
    if (promotion.max_uses === null || promotion.max_uses <= 0) {
        return null;
    }

    return Math.min(
        100,
        Math.round((promotion.used_count / promotion.max_uses) * 100),
    );
}
