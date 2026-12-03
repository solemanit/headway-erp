import type { ApexOptions } from 'apexcharts';
import { computed, type ComputedRef } from 'vue';
import { useMoney } from '@/composables/useMoney';
import { useUiStore } from '@/stores/ui';
import { formatNumber } from '@/utils/format';
import { CHART_COLORS } from './apexChart';

/** Axis chart series: one named line/bar/area of values per category. */
export interface ChartSeries {
    name: string;
    data: Array<number | null>;
}

export interface ChartValueOptions {
    /** Format values as money (institute currency symbol). */
    currency?: boolean;
    /** Custom formatter for tooltips/data labels. */
    valueFormatter?: (value: number) => string;
}

const compactFormatter = new Intl.NumberFormat('en', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function isPlainObject(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/** Deep-merge chart options (arrays and functions are replaced, not merged). */
export function mergeOptions<T extends Record<string, unknown>>(
    base: T,
    override?: Record<string, unknown>,
): T {
    if (!override) {
        return base;
    }
    const result: Record<string, unknown> = { ...base };
    for (const [key, value] of Object.entries(override)) {
        const current = result[key];
        result[key] =
            isPlainObject(current) && isPlainObject(value)
                ? mergeOptions(current, value)
                : value;
    }
    return result as T;
}

export interface ChartTheme {
    isDark: ComputedRef<boolean>;
    /** Full value (tooltips): "৳ 1,250.00" or "1,250". */
    formatValue: (value: number) => string;
    /** Short value (axes): "৳ 1.3M" or "1.3K". */
    formatAxis: (value: number) => string;
    /** TailAdmin base options, reactive to dark mode. */
    baseOptions: ComputedRef<ApexOptions>;
}

export function useChartTheme(options: ChartValueOptions = {}): ChartTheme {
    const ui = useUiStore();
    const money = useMoney();
    const isDark = computed(() => ui.isDark);

    const formatValue = (value: number): string => {
        if (options.valueFormatter) {
            return options.valueFormatter(value);
        }
        if (options.currency) {
            return money.format(value);
        }
        return formatNumber(value, {
            decimals: Number.isInteger(value) ? 0 : 2,
        });
    };

    const formatAxis = (value: number): string => {
        if (!Number.isFinite(value)) {
            return '';
        }
        const compact =
            Math.abs(value) >= 1000
                ? compactFormatter.format(value)
                : formatNumber(value, {
                      decimals: Number.isInteger(value) ? 0 : 1,
                  });
        return options.currency ? `${money.symbol.value} ${compact}` : compact;
    };

    const baseOptions = computed<ApexOptions>(() => {
        const text = isDark.value ? '#98a2b3' : '#667085';
        const grid = isDark.value ? '#1d2939' : '#f2f4f7';

        return {
            chart: {
                fontFamily: 'Outfit, ui-sans-serif, system-ui, sans-serif',
                foreColor: text,
                toolbar: { show: false },
                zoom: { enabled: false },
                background: 'transparent',
                animations: {
                    enabled: !window.matchMedia?.(
                        '(prefers-reduced-motion: reduce)',
                    ).matches,
                },
            },
            colors: CHART_COLORS,
            theme: { mode: isDark.value ? 'dark' : 'light' },
            dataLabels: { enabled: false },
            grid: {
                borderColor: grid,
                strokeDashArray: 0,
                xaxis: { lines: { show: false } },
                yaxis: { lines: { show: true } },
            },
            legend: {
                show: true,
                position: 'top',
                horizontalAlign: 'left',
                fontFamily: 'Outfit, ui-sans-serif, system-ui, sans-serif',
                labels: { colors: text },
                markers: { size: 5, shape: 'circle' },
            },
            tooltip: {
                theme: isDark.value ? 'dark' : 'light',
                y: { formatter: (value: number) => formatValue(value) },
            },
            xaxis: {
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: { style: { colors: text, fontSize: '12px' } },
                tooltip: { enabled: false },
            },
            yaxis: {
                labels: {
                    style: { colors: [text], fontSize: '12px' },
                    formatter: (value: number) => formatAxis(value),
                },
            },
            states: {
                hover: { filter: { type: 'lighten' } },
            },
        };
    });

    return { isDark, formatValue, formatAxis, baseOptions };
}
