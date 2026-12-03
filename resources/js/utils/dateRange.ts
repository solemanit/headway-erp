import { parseDate, toDateString } from './format';

export interface DateRange {
    from: string | null;
    to: string | null;
}

export type DateRangePreset =
    | 'today'
    | 'yesterday'
    | 'last_7_days'
    | 'last_30_days'
    | 'this_week'
    | 'last_week'
    | 'this_month'
    | 'last_month'
    | 'this_quarter'
    | 'this_year'
    | 'last_year'
    | 'this_fiscal_year'
    | 'last_fiscal_year';

export const DATE_RANGE_PRESET_LABELS: Record<DateRangePreset, string> = {
    today: 'Today',
    yesterday: 'Yesterday',
    last_7_days: 'Last 7 days',
    last_30_days: 'Last 30 days',
    this_week: 'This week',
    last_week: 'Last week',
    this_month: 'This month',
    last_month: 'Last month',
    this_quarter: 'This quarter',
    this_year: 'This year',
    last_year: 'Last year',
    this_fiscal_year: 'This fiscal year',
    last_fiscal_year: 'Last fiscal year',
};

export const DEFAULT_DATE_RANGE_PRESETS: DateRangePreset[] = [
    'today',
    'yesterday',
    'last_7_days',
    'this_week',
    'this_month',
    'last_month',
    'this_year',
    'this_fiscal_year',
    'last_fiscal_year',
];

export interface DateRangeOptions {
    /** Reference "today" (defaults to now). */
    today?: Date;
    /** 0 = Sunday … 6 = Saturday. Defaults to Saturday (Bangladesh working week). */
    weekStartsOn?: number;
    /** First month of the fiscal year (1–12). Defaults to July (§10 settings). */
    fiscalYearStartMonth?: number;
}

function addDays(date: Date, days: number): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

function startOfDay(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

function range(from: Date, to: Date): DateRange {
    return { from: toDateString(from), to: toDateString(to) };
}

/** The fiscal year containing `date` (e.g. Jul 2026 – Jun 2027). */
export function fiscalYearRange(date: Date, startMonth = 7): DateRange {
    const monthIndex = startMonth - 1;
    const startYear =
        date.getMonth() >= monthIndex
            ? date.getFullYear()
            : date.getFullYear() - 1;

    return range(
        new Date(startYear, monthIndex, 1),
        new Date(startYear + 1, monthIndex, 0),
    );
}

/** "2026-2027" for any date within Jul 2026 – Jun 2027 (when startMonth = 7). */
export function fiscalYearLabel(date: Date, startMonth = 7): string {
    const from = parseDate(fiscalYearRange(date, startMonth).from);
    const startYear = from ? from.getFullYear() : date.getFullYear();

    return startMonth === 1 ? `${startYear}` : `${startYear}-${startYear + 1}`;
}

/** Resolve a preset into a concrete { from, to } range of "YYYY-MM-DD" dates. */
export function resolveDateRangePreset(
    preset: DateRangePreset,
    options: DateRangeOptions = {},
): DateRange {
    const today = startOfDay(options.today ?? new Date());
    const weekStartsOn = options.weekStartsOn ?? 6;
    const fiscalStart = options.fiscalYearStartMonth ?? 7;
    const year = today.getFullYear();
    const month = today.getMonth();

    switch (preset) {
        case 'today':
            return range(today, today);
        case 'yesterday': {
            const yesterday = addDays(today, -1);
            return range(yesterday, yesterday);
        }
        case 'last_7_days':
            return range(addDays(today, -6), today);
        case 'last_30_days':
            return range(addDays(today, -29), today);
        case 'this_week': {
            const offset = (today.getDay() - weekStartsOn + 7) % 7;
            const start = addDays(today, -offset);
            return range(start, addDays(start, 6));
        }
        case 'last_week': {
            const offset = (today.getDay() - weekStartsOn + 7) % 7;
            const start = addDays(today, -offset - 7);
            return range(start, addDays(start, 6));
        }
        case 'this_month':
            return range(
                new Date(year, month, 1),
                new Date(year, month + 1, 0),
            );
        case 'last_month':
            return range(
                new Date(year, month - 1, 1),
                new Date(year, month, 0),
            );
        case 'this_quarter': {
            const quarterStart = Math.floor(month / 3) * 3;
            return range(
                new Date(year, quarterStart, 1),
                new Date(year, quarterStart + 3, 0),
            );
        }
        case 'this_year':
            return range(new Date(year, 0, 1), new Date(year, 11, 31));
        case 'last_year':
            return range(new Date(year - 1, 0, 1), new Date(year - 1, 11, 31));
        case 'this_fiscal_year':
            return fiscalYearRange(today, fiscalStart);
        case 'last_fiscal_year': {
            const current = fiscalYearRange(today, fiscalStart);
            const currentStart = parseDate(current.from) ?? today;
            return fiscalYearRange(addDays(currentStart, -1), fiscalStart);
        }
    }
}

/** Find which preset (if any) exactly matches a range. */
export function matchDateRangePreset(
    value: DateRange,
    presets: DateRangePreset[],
    options: DateRangeOptions = {},
): DateRangePreset | null {
    if (!value.from || !value.to) {
        return null;
    }
    for (const preset of presets) {
        const resolved = resolveDateRangePreset(preset, options);
        if (resolved.from === value.from && resolved.to === value.to) {
            return preset;
        }
    }

    return null;
}
