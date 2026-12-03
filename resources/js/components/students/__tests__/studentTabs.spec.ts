import { describe, expect, it } from 'vite-plus/test';
import type { StudentAbilities } from '@/types/students';
import { canSeeStudentTab, studentProfileTabs } from '../studentTabs';

function abilities(
    overrides: Partial<StudentAbilities> = {},
): StudentAbilities {
    return {
        edit: true,
        change_status: true,
        delete: false,
        print: true,
        view_enrollments: true,
        view_invoices: true,
        view_payments: true,
        enroll: true,
        ...overrides,
    };
}

function permissions(...granted: string[]): (permission: string) => boolean {
    return (permission) => granted.includes(permission);
}

const values = (tabs: { value: string }[]) => tabs.map((tab) => tab.value);

describe('student profile tabs', () => {
    it('shows every tab when the API allows all history lists', () => {
        const tabs = studentProfileTabs(
            {
                can: abilities(),
                summary: { enrollments_count: 4 },
            },
            permissions(),
        );

        expect(values(tabs)).toEqual([
            'profile',
            'enrollments',
            'invoices',
            'payments',
        ]);
        expect(tabs.find((tab) => tab.value === 'enrollments')?.badge).toBe(4);
    });

    it('hides history tabs the user may not view (Instructor role)', () => {
        const tabs = studentProfileTabs(
            {
                can: abilities({
                    view_invoices: false,
                    view_payments: false,
                }),
            },
            permissions('students.view', 'enrollments.view'),
        );

        expect(values(tabs)).toEqual(['profile', 'enrollments']);
    });

    it('always keeps the profile tab', () => {
        const tabs = studentProfileTabs(
            {
                can: abilities({
                    view_enrollments: false,
                    view_invoices: false,
                    view_payments: false,
                }),
            },
            permissions(),
        );

        expect(values(tabs)).toEqual(['profile']);
    });

    it('lets the API hint win over the local permission list', () => {
        expect(
            canSeeStudentTab(
                'invoices',
                { view_invoices: false },
                permissions('invoices.view'),
            ),
        ).toBe(false);
        expect(
            canSeeStudentTab(
                'payments',
                { view_payments: true },
                permissions(),
            ),
        ).toBe(true);
    });

    it('falls back to the permission when the hint is missing', () => {
        const tabs = studentProfileTabs(
            { can: null },
            permissions('enrollments.view', 'payments.view'),
        );

        expect(values(tabs)).toEqual(['profile', 'enrollments', 'payments']);
    });
});
