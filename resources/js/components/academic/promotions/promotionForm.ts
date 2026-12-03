import type {
    DiscountType,
    Promotion,
    PromotionPayload,
} from '@/types/academic';
import type { DateRange } from '@/utils/dateRange';
import { normalizeMoneyInput } from '@/utils/format';
import { toId } from '../courses/courseForm';

export const DISCOUNT_TYPE_OPTIONS: ReadonlyArray<{
    value: DiscountType;
    label: string;
    description: string;
}> = [
    {
        value: 'percentage',
        label: 'Percentage',
        description: 'A share of the regular fee (up to 100%).',
    },
    {
        value: 'fixed',
        label: 'Fixed amount',
        description: 'A flat amount off the regular fee.',
    },
];

export interface PromotionFormState {
    code: string;
    name: string;
    description: string;
    discount_type: DiscountType;
    /** Decimal string ("15", "500.00"). */
    discount_value: string | null;
    /** null = every discount-eligible course. */
    course_id: number | string | null;
    validity: DateRange;
    max_uses: number | null;
    is_active: boolean;
}

export function emptyPromotionForm(): PromotionFormState {
    return {
        code: '',
        name: '',
        description: '',
        discount_type: 'percentage',
        discount_value: null,
        course_id: null,
        validity: { from: null, to: null },
        max_uses: null,
        is_active: true,
    };
}

export function promotionToForm(promotion: Promotion): PromotionFormState {
    return {
        code: promotion.code,
        name: promotion.name,
        description: promotion.description ?? '',
        discount_type: promotion.discount_type,
        discount_value: promotion.discount_value,
        course_id: promotion.course_id,
        validity: { from: promotion.starts_at, to: promotion.ends_at },
        max_uses: promotion.max_uses,
        is_active: promotion.is_active,
    };
}

/** Promotion codes are trimmed and upper-cased (PromotionService::normalizeCode). */
export function normalizePromotionCode(code: string): string {
    return code.trim().toUpperCase();
}

function blankToNull(value: string | null | undefined): string | null {
    const trimmed = (value ?? '').trim();
    return trimmed === '' ? null : trimmed;
}

/** POST/PUT /promotions body. The discount value is sent as a 2-decimal string. */
export function buildPromotionPayload(
    form: PromotionFormState,
): PromotionPayload {
    const maxUses =
        form.max_uses === null || Number.isNaN(form.max_uses)
            ? null
            : Math.trunc(form.max_uses);

    return {
        code: normalizePromotionCode(form.code),
        name: form.name.trim().replace(/\s+/g, ' '),
        description: blankToNull(form.description),
        discount_type: form.discount_type,
        discount_value: normalizeMoneyInput(form.discount_value),
        course_id: toId(form.course_id),
        starts_at: blankToNull(form.validity.from),
        ends_at: blankToNull(form.validity.to),
        max_uses: maxUses,
        is_active: form.is_active,
    };
}

/** Full PUT body for an existing promotion with some fields changed (e.g. is_active). */
export function promotionPayloadWith(
    promotion: Promotion,
    changes: Partial<PromotionPayload>,
): PromotionPayload {
    return {
        ...buildPromotionPayload(promotionToForm(promotion)),
        ...changes,
    };
}

/** Field errors for the validity range (starts_at / ends_at). */
export function validityError(
    errors: Readonly<Record<string, string[]>>,
): string | undefined {
    return errors.starts_at?.[0] ?? errors.ends_at?.[0];
}
