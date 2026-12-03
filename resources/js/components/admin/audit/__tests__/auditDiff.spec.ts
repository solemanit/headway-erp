import { describe, expect, it } from 'vite-plus/test';
import {
    buildAuditDiff,
    changedFieldCount,
    formatAuditValue,
} from '../auditDiff';
import { auditEventTone, suggestionOptions } from '../auditOptions';

describe('buildAuditDiff', () => {
    it('classifies changed, unchanged, added and removed keys', () => {
        const rows = buildAuditDiff(
            {
                name: 'Web Design',
                fee: '12000.00',
                status: 'draft',
                meta: { a: 1, b: 2 },
            },
            {
                name: 'Web Design Pro',
                fee: '12000.00',
                duration: 3,
                meta: { b: 2, a: 1 },
            },
        );
        const byKey = Object.fromEntries(rows.map((row) => [row.key, row]));

        expect(byKey.name?.status).toBe('changed');
        expect(byKey.fee?.status).toBe('unchanged');
        expect(byKey.meta?.status).toBe('unchanged');
        expect(byKey.status?.status).toBe('removed');
        expect(byKey.duration?.status).toBe('added');
        expect(byKey.duration?.hasBefore).toBe(false);
        expect(byKey.name?.label).toBe('Name');
    });

    it('handles created and deleted entries with one side missing', () => {
        expect(
            buildAuditDiff(null, { code: 'WD-01' }).map((row) => row.status),
        ).toEqual(['added']);
        expect(
            buildAuditDiff({ code: 'WD-01' }, undefined).map(
                (row) => row.status,
            ),
        ).toEqual(['removed']);
        expect(changedFieldCount({ a: 1, b: 2 }, { a: 1, b: 3 })).toBe(1);
    });
});

describe('formatAuditValue', () => {
    it('labels special values', () => {
        expect(formatAuditValue(undefined).kind).toBe('missing');
        expect(formatAuditValue('x', false).kind).toBe('missing');
        expect(formatAuditValue(null)).toEqual({ kind: 'null', text: 'null' });
        expect(formatAuditValue('')).toEqual({
            kind: 'empty',
            text: '(empty)',
        });
        expect(formatAuditValue('********').kind).toBe('masked');
        expect(formatAuditValue(true)).toEqual({
            kind: 'boolean',
            text: 'true',
        });
        expect(formatAuditValue(12)).toEqual({ kind: 'number', text: '12' });
        expect(formatAuditValue(['pdf', 'zip'])).toEqual({
            kind: 'text',
            text: 'pdf, zip',
        });
        expect(formatAuditValue({ cash: '1110' }).kind).toBe('json');
    });
});

describe('audit options', () => {
    it('tones events by their verb', () => {
        expect(auditEventTone('created')).toBe('success');
        expect(auditEventTone('invoice.cancelled')).toBe('error');
        expect(auditEventTone('updated')).toBe('info');
    });

    it('suggests matches, the typed value and the current value', () => {
        const options = [
            { value: 'created', label: 'Created' },
            { value: 'updated', label: 'Updated' },
        ];
        expect(
            suggestionOptions(options, 'creat', null).map((o) => o.value),
        ).toEqual(['created', 'creat']);
        expect(
            suggestionOptions(options, '', 'payment.voided').map(
                (o) => o.value,
            ),
        ).toEqual(['created', 'updated', 'payment.voided']);
    });
});
