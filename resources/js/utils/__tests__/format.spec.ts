import { describe, expect, it } from 'vite-plus/test';
import {
    formatDate,
    formatDateTime,
    formatFileSize,
    formatMoney,
    formatNumber,
    formatRelativeTime,
    formatTime,
    humanize,
    initials,
    normalizeMoneyInput,
    toDateString,
} from '../format';

describe('formatMoney', () => {
    it('formats API decimal strings with the taka symbol', () => {
        expect(formatMoney('1250.00')).toBe('৳ 1,250.00');
        expect(formatMoney('1250')).toBe('৳ 1,250.00');
        expect(formatMoney('0.5')).toBe('৳ 0.50');
        expect(formatMoney('0')).toBe('৳ 0.00');
    });

    it('accepts numbers and a custom symbol', () => {
        expect(formatMoney(1250.5)).toBe('৳ 1,250.50');
        expect(formatMoney(1250.5, { symbol: '$' })).toBe('$ 1,250.50');
        expect(formatMoney(1250.5, { symbol: false })).toBe('1,250.50');
    });

    it('formats negative amounts with a leading minus', () => {
        expect(formatMoney('-20')).toBe('-৳ 20.00');
        expect(formatMoney('-1234567.891')).toBe('-৳ 1,234,567.89');
    });

    it('rounds half up on the string without float errors', () => {
        expect(formatMoney('1.005')).toBe('৳ 1.01');
        expect(formatMoney('2.675')).toBe('৳ 2.68');
        expect(formatMoney('9999999999999.99')).toBe('৳ 9,999,999,999,999.99');
    });

    it('returns the fallback for empty or invalid input', () => {
        expect(formatMoney(null)).toBe('—');
        expect(formatMoney(undefined)).toBe('—');
        expect(formatMoney('')).toBe('—');
        expect(formatMoney('abc')).toBe('—');
        expect(formatMoney(null, { fallback: '৳ 0.00' })).toBe('৳ 0.00');
    });
});

describe('number helpers', () => {
    it('groups thousands', () => {
        expect(formatNumber(1234567)).toBe('1,234,567');
        expect(formatNumber('1234.567', { decimals: 2 })).toBe('1,234.57');
        expect(formatNumber(null)).toBe('—');
    });

    it('normalises money input to two decimals', () => {
        expect(normalizeMoneyInput('1,250.5')).toBe('1250.50');
        expect(normalizeMoneyInput('0.004')).toBe('0.00');
        expect(normalizeMoneyInput('12')).toBe('12.00');
        expect(normalizeMoneyInput('')).toBeNull();
    });

    it('formats file sizes', () => {
        expect(formatFileSize(512)).toBe('512 B');
        expect(formatFileSize(1536)).toBe('1.5 KB');
        expect(formatFileSize(20 * 1024 * 1024)).toBe('20 MB');
    });
});

describe('date helpers', () => {
    it('formats Y-m-d dates without timezone shifts', () => {
        expect(formatDate('2026-12-01')).toBe('01 Dec 2026');
        expect(formatDate('2027-01-31')).toBe('31 Jan 2027');
        expect(formatDate(null)).toBe('—');
        expect(formatDate('not a date')).toBe('—');
    });

    it('formats datetimes in Asia/Dhaka', () => {
        expect(formatDateTime('2026-12-01T08:30:00Z')).toBe(
            '01 Dec 2026, 02:30 PM',
        );
        expect(formatDateTime('2026-12-01T20:15:00+06:00')).toBe(
            '01 Dec 2026, 08:15 PM',
        );
        expect(formatDate('2026-11-30T20:00:00Z')).toBe('01 Dec 2026');
    });

    it('formats times of day', () => {
        expect(formatTime('14:30:00')).toBe('02:30 PM');
        expect(formatTime('09:05')).toBe('09:05 AM');
        expect(formatTime('00:15')).toBe('12:15 AM');
    });

    it('describes relative times', () => {
        const now = new Date('2026-12-01T12:00:00Z');
        expect(formatRelativeTime('2026-12-01T11:59:40Z', now)).toBe(
            'just now',
        );
        expect(formatRelativeTime('2026-12-01T11:55:00Z', now)).toBe(
            '5 minutes ago',
        );
        expect(formatRelativeTime('2026-12-01T09:00:00Z', now)).toBe(
            '3 hours ago',
        );
        expect(formatRelativeTime('2026-11-30T12:00:00Z', now)).toBe(
            'yesterday',
        );
        expect(formatRelativeTime('2026-12-04T12:00:00Z', now)).toBe(
            'in 3 days',
        );
        expect(formatRelativeTime('2026-09-01T12:00:00Z', now)).toBe(
            '01 Sep 2026',
        );
    });

    it('serialises local dates as Y-m-d', () => {
        expect(toDateString(new Date(2026, 11, 1))).toBe('2026-12-01');
    });
});

describe('text helpers', () => {
    it('humanizes enum values', () => {
        expect(humanize('partially_paid')).toBe('Partially Paid');
        expect(humanize('bank_transfer')).toBe('Bank Transfer');
        expect(humanize('pending_approval')).toBe('Pending Approval');
        expect(humanize('vat_payable')).toBe('VAT Payable');
        expect(humanize(null)).toBe('');
    });

    it('builds initials', () => {
        expect(initials('Musharof Chowdhury')).toBe('MC');
        expect(initials('Rahim')).toBe('R');
        expect(initials('')).toBe('?');
    });
});
