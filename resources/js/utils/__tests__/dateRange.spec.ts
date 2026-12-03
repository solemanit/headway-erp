import { describe, expect, it } from 'vite-plus/test';
import {
    fiscalYearLabel,
    fiscalYearRange,
    matchDateRangePreset,
    resolveDateRangePreset,
} from '../dateRange';

// Tuesday, 1 December 2026
const today = new Date(2026, 11, 1);

describe('date range presets', () => {
    it('resolves calendar presets', () => {
        expect(resolveDateRangePreset('today', { today })).toEqual({
            from: '2026-12-01',
            to: '2026-12-01',
        });
        expect(resolveDateRangePreset('yesterday', { today })).toEqual({
            from: '2026-11-30',
            to: '2026-11-30',
        });
        expect(resolveDateRangePreset('this_month', { today })).toEqual({
            from: '2026-12-01',
            to: '2026-12-31',
        });
        expect(resolveDateRangePreset('last_month', { today })).toEqual({
            from: '2026-11-01',
            to: '2026-11-30',
        });
        expect(resolveDateRangePreset('this_year', { today })).toEqual({
            from: '2026-01-01',
            to: '2026-12-31',
        });
        expect(resolveDateRangePreset('last_7_days', { today })).toEqual({
            from: '2026-11-25',
            to: '2026-12-01',
        });
    });

    it('starts the week on the configured day (Saturday by default)', () => {
        expect(resolveDateRangePreset('this_week', { today })).toEqual({
            from: '2026-11-28',
            to: '2026-12-04',
        });
        expect(
            resolveDateRangePreset('this_week', { today, weekStartsOn: 1 }),
        ).toEqual({ from: '2026-11-30', to: '2026-12-06' });
    });

    it('uses a July–June fiscal year by default', () => {
        expect(resolveDateRangePreset('this_fiscal_year', { today })).toEqual({
            from: '2026-07-01',
            to: '2027-06-30',
        });
        expect(resolveDateRangePreset('last_fiscal_year', { today })).toEqual({
            from: '2025-07-01',
            to: '2026-06-30',
        });
        expect(fiscalYearRange(new Date(2027, 2, 15))).toEqual({
            from: '2026-07-01',
            to: '2027-06-30',
        });
        expect(fiscalYearRange(new Date(2026, 5, 30))).toEqual({
            from: '2025-07-01',
            to: '2026-06-30',
        });
        expect(fiscalYearLabel(today)).toBe('2026-2027');
    });

    it('matches a range back to its preset', () => {
        const presets = ['today', 'this_month', 'this_fiscal_year'] as const;
        expect(
            matchDateRangePreset(
                { from: '2026-12-01', to: '2026-12-31' },
                [...presets],
                { today },
            ),
        ).toBe('this_month');
        expect(
            matchDateRangePreset(
                { from: '2026-12-02', to: '2026-12-31' },
                [...presets],
                { today },
            ),
        ).toBeNull();
        expect(
            matchDateRangePreset({ from: null, to: null }, [...presets], {
                today,
            }),
        ).toBeNull();
    });
});
