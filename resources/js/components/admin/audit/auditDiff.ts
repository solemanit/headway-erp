import { humanize } from '@/utils/format';
import { sameJson } from '../json';

/**
 * Old → new value comparison for an audit entry (AuditLogResource
 * old_values / new_values). Automatic "updated" entries only contain the
 * changed columns; "created" has only new values, deletions only old ones.
 */

export type AuditDiffStatus = 'added' | 'removed' | 'changed' | 'unchanged';

export interface AuditDiffRow {
    key: string;
    label: string;
    before: unknown;
    after: unknown;
    hasBefore: boolean;
    hasAfter: boolean;
    status: AuditDiffStatus;
}

/** Value used by the Auditable trait for hidden attributes (passwords, tokens). */
export const MASKED_VALUE = '********';

function has(record: Record<string, unknown>, key: string): boolean {
    return Object.prototype.hasOwnProperty.call(record, key);
}

export function buildAuditDiff(
    oldValues: Record<string, unknown> | null | undefined,
    newValues: Record<string, unknown> | null | undefined,
): AuditDiffRow[] {
    const before = oldValues ?? {};
    const after = newValues ?? {};
    const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])];

    return keys.map((key) => {
        const hasBefore = has(before, key);
        const hasAfter = has(after, key);
        let status: AuditDiffStatus;
        if (hasBefore && hasAfter) {
            status = sameJson(before[key], after[key])
                ? 'unchanged'
                : 'changed';
        } else {
            status = hasAfter ? 'added' : 'removed';
        }

        return {
            key,
            label: humanize(key),
            before: hasBefore ? before[key] : undefined,
            after: hasAfter ? after[key] : undefined,
            hasBefore,
            hasAfter,
            status,
        };
    });
}

export type AuditValueKind =
    | 'missing'
    | 'null'
    | 'empty'
    | 'boolean'
    | 'masked'
    | 'number'
    | 'text'
    | 'json';

export interface FormattedAuditValue {
    kind: AuditValueKind;
    text: string;
}

/** How to display one value in the diff / metadata tables. */
export function formatAuditValue(
    value: unknown,
    present = true,
): FormattedAuditValue {
    if (!present || value === undefined) {
        return { kind: 'missing', text: '—' };
    }
    if (value === null) {
        return { kind: 'null', text: 'null' };
    }
    if (typeof value === 'boolean') {
        return { kind: 'boolean', text: value ? 'true' : 'false' };
    }
    if (typeof value === 'number' || typeof value === 'bigint') {
        return { kind: 'number', text: value.toString() };
    }
    if (typeof value === 'string') {
        if (value === '') {
            return { kind: 'empty', text: '(empty)' };
        }
        if (value === MASKED_VALUE) {
            return { kind: 'masked', text: 'Hidden' };
        }
        return { kind: 'text', text: value };
    }
    if (
        Array.isArray(value) &&
        value.every((item) => typeof item !== 'object')
    ) {
        return {
            kind: 'text',
            text: value.length === 0 ? '[]' : value.map(String).join(', '),
        };
    }

    return { kind: 'json', text: JSON.stringify(value, null, 2) };
}

/** Number of fields an entry touched (for the list's "Changes" column). */
export function changedFieldCount(
    oldValues: Record<string, unknown> | null | undefined,
    newValues: Record<string, unknown> | null | undefined,
): number {
    return buildAuditDiff(oldValues, newValues).filter(
        (row) => row.status !== 'unchanged',
    ).length;
}
