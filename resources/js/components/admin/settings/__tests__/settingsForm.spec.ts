import { describe, expect, it } from 'vite-plus/test';
import type { SettingItem } from '@/types/settings';
import {
    buildSettingsPayload,
    changedSettingKeys,
    draftFromItems,
    mergeServerValues,
    normalizeSettingValue,
    numberPreview,
    resolveControl,
    settingError,
    settingValuesEqual,
    sortDocumentTypes,
    unmatchedErrors,
} from '../settingsForm';

function item(
    key: string,
    type: SettingItem['type'],
    value: SettingItem['value'],
    extra: Partial<SettingItem> = {},
): SettingItem {
    return { key, label: key, type, value, is_public: false, ...extra };
}

/** A group as returned by GET /settings (values already cast by the API). */
const items: SettingItem[] = [
    item('institute_name', 'string', 'Headway IT'),
    item('address', 'string', null),
    item('logo_path', 'file', 'https://example.test/storage/logo.png'),
    item('invoice_due_days', 'integer', 7),
    item('max_discount_without_approval_percent', 'decimal', '20.00'),
    item('tax_enabled', 'boolean', false),
    item('payment_method_accounts', 'json', {
        cash: '1110',
        bkash: '1121',
    }),
    item('allowed_document_types', 'json', ['pdf', 'docx']),
];

describe('settings drafts', () => {
    it('excludes file settings from the editable draft', () => {
        const draft = draftFromItems(items);
        expect(Object.keys(draft)).not.toContain('logo_path');
        expect(draft.invoice_due_days).toBe(7);
    });

    it('copies json values so editing the draft never mutates the source', () => {
        const draft = draftFromItems(items);
        (draft.payment_method_accounts as Record<string, string>).cash = '9999';
        expect(items[6]?.value).toEqual({ cash: '1110', bkash: '1121' });
    });

    it('reports no changes for an untouched draft', () => {
        const draft = draftFromItems(items);
        expect(changedSettingKeys(items, draft)).toEqual([]);
        expect(buildSettingsPayload(items, draft)).toEqual({});
    });
});

describe('field change diff → PUT payload', () => {
    it('ignores edits that normalise to the stored value', () => {
        const draft = {
            ...draftFromItems(items),
            institute_name: '  Headway IT ',
            address: '',
            invoice_due_days: '7',
            max_discount_without_approval_percent: '20',
            payment_method_accounts: { bkash: '1121', cash: '1110' },
        };
        expect(changedSettingKeys(items, draft)).toEqual([]);
    });

    it('sends only changed keys, normalised per type', () => {
        const draft = {
            ...draftFromItems(items),
            institute_name: ' Headway IT Institute ',
            invoice_due_days: '14',
            max_discount_without_approval_percent: ' 12.5 ',
            tax_enabled: true,
            allowed_document_types: ['pdf', 'docx', 'zip'],
        };

        expect(buildSettingsPayload(items, draft)).toEqual({
            institute_name: 'Headway IT Institute',
            invoice_due_days: 14,
            max_discount_without_approval_percent: '12.5',
            tax_enabled: true,
            allowed_document_types: ['pdf', 'docx', 'zip'],
        });
    });

    it('clears an optional string with null', () => {
        const stored = [item('address', 'string', 'Dhaka')];
        expect(buildSettingsPayload(stored, { address: '   ' })).toEqual({
            address: null,
        });
    });

    it('sends the whole json object when one payment method changes', () => {
        const draft = {
            ...draftFromItems(items),
            payment_method_accounts: { cash: '1110', bkash: '1122' },
        };
        expect(buildSettingsPayload(items, draft)).toEqual({
            payment_method_accounts: { cash: '1110', bkash: '1122' },
        });
    });

    it('never sends file settings, even if present in the draft', () => {
        const draft = { ...draftFromItems(items), logo_path: null };
        expect(buildSettingsPayload(items, draft)).toEqual({});
    });
});

describe('value helpers', () => {
    it('normalises values for the API', () => {
        expect(normalizeSettingValue('string', '  HIT ')).toBe('HIT');
        expect(normalizeSettingValue('string', '')).toBeNull();
        expect(normalizeSettingValue('integer', '12')).toBe(12);
        expect(normalizeSettingValue('integer', 'abc')).toBe('abc');
        expect(normalizeSettingValue('integer', '')).toBeNull();
        expect(normalizeSettingValue('decimal', 5)).toBe('5');
        expect(normalizeSettingValue('boolean', 1)).toBe(true);
    });

    it('compares numbers numerically and json regardless of key order', () => {
        expect(settingValuesEqual('decimal', '20.00', '20')).toBe(true);
        expect(settingValuesEqual('integer', 7, '7')).toBe(true);
        expect(settingValuesEqual('integer', 7, null)).toBe(false);
        expect(settingValuesEqual('json', { a: 1, b: 2 }, { b: 2, a: 1 })).toBe(
            true,
        );
        expect(settingValuesEqual('json', ['pdf', 'doc'], ['doc', 'pdf'])).toBe(
            false,
        );
    });

    it('keeps document types unique and in safe-list order', () => {
        expect(sortDocumentTypes(['zip', 'pdf', 'exe', 'pdf', 'docx'])).toEqual(
            ['pdf', 'docx', 'zip'],
        );
    });

    it('picks a control per key and type', () => {
        expect(resolveControl(items[2]!)).toBe('logo');
        expect(resolveControl(items[6]!)).toBe('payment-accounts');
        expect(resolveControl(items[7]!)).toBe('document-types');
        expect(resolveControl(items[5]!)).toBe('switch');
        expect(
            resolveControl(
                item('financial_year_start_month', 'integer', 7, {
                    options: [{ value: 7, label: 'July' }],
                }),
            ),
        ).toBe('select');
        expect(resolveControl(item('unknown_json', 'json', {}))).toBe('json');
    });

    it('previews generated numbers for prefixes', () => {
        expect(numberPreview('invoice_prefix', 'INV', 2026)).toBe(
            'INV-2026-000001',
        );
        expect(numberPreview('employee_prefix', 'EMP', 2026)).toBe('EMP-0001');
        expect(numberPreview('institute_name', 'X', 2026)).toBeNull();
    });
});

describe('after saving', () => {
    it('follows the server for untouched and saved keys, keeps other drafts', () => {
        const next = items.map((setting) =>
            setting.key === 'invoice_due_days'
                ? { ...setting, value: 14 }
                : setting.key === 'institute_name'
                  ? { ...setting, value: 'Renamed elsewhere' }
                  : setting,
        );
        const draft = {
            ...draftFromItems(items),
            invoice_due_days: '14',
            tax_enabled: true,
        };

        const merged = mergeServerValues(items, next, draft, [
            'invoice_due_days',
        ]);

        expect(merged.invoice_due_days).toBe(14);
        expect(merged.institute_name).toBe('Renamed elsewhere');
        expect(merged.tax_enabled).toBe(true);
        expect(changedSettingKeys(next, merged)).toEqual(['tax_enabled']);
    });
});

describe('422 errors → fields', () => {
    const errors = {
        invoice_due_days: [
            'The invoice due days must not be greater than 365.',
        ],
        'payment_method_accounts.bkash': [
            'The account 9999 does not exist, is inactive or is a group account.',
        ],
        settings: ['Provide at least one setting to update.'],
    };

    it('maps own and nested keys to their setting', () => {
        expect(settingError(errors, 'invoice_due_days')).toBe(
            'The invoice due days must not be greater than 365.',
        );
        expect(settingError(errors, 'payment_method_accounts')).toContain(
            'account 9999',
        );
        expect(settingError(errors, 'tax_rate')).toBeUndefined();
    });

    it('collects errors that belong to no field', () => {
        expect(
            unmatchedErrors(errors, [
                'invoice_due_days',
                'payment_method_accounts',
            ]),
        ).toEqual(['Provide at least one setting to update.']);
    });
});
