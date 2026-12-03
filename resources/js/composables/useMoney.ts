import { computed, type ComputedRef } from 'vue';
import { useSettingsStore } from '@/stores/settings';
import {
    formatMoney,
    normalizeMoneyInput,
    type MoneyFormatOptions,
    type NumericInput,
} from '@/utils/format';

export interface UseMoney {
    /** "1250" → "৳ 1,250.00" using the institute currency symbol. */
    format: (value: NumericInput, options?: MoneyFormatOptions) => string;
    /** Same without the symbol: "1,250.00". */
    formatPlain: (value: NumericInput) => string;
    /** User input → normalised 2-decimal string ("1,250.5" → "1250.50"), or null. */
    normalize: (value: NumericInput) => string | null;
    symbol: ComputedRef<string>;
    code: ComputedRef<string>;
}

/** Money display helper. Never do authoritative money arithmetic in the browser. */
export function useMoney(): UseMoney {
    const settings = useSettingsStore();
    const symbol = computed(() => settings.currencySymbol);
    const code = computed(() => settings.currencyCode);

    return {
        format: (value, options = {}) =>
            formatMoney(value, {
                ...options,
                symbol: options.symbol ?? symbol.value,
            }),
        formatPlain: (value) => formatMoney(value, { symbol: false }),
        normalize: normalizeMoneyInput,
        symbol,
        code,
    };
}
