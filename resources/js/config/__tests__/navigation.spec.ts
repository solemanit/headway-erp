import { describe, expect, it } from 'vite-plus/test';
import {
    filterNavigation,
    flattenNavigation,
    isNavItemActive,
    navigation,
    searchNavigation,
    type NavItem,
} from '../navigation';

function canWith(granted: string[]) {
    const set = new Set(granted);
    return (
        permission: string | readonly string[] | null | undefined,
    ): boolean => {
        if (!permission) {
            return true;
        }
        const list = typeof permission === 'string' ? [permission] : permission;
        return list.length === 0 || list.some((name) => set.has(name));
    };
}

function labels(sections: ReturnType<typeof filterNavigation>): string[] {
    return sections.map((section) => section.label);
}

describe('navigation config', () => {
    it('defines every sidebar section from ARCHITECTURE §12.3', () => {
        expect(navigation.map((section) => section.label)).toEqual([
            'Main',
            'Academic',
            'Students',
            'Finance',
            'Accounting',
            'HR & Attendance',
            'Reports',
            'Administration',
        ]);
        const paths = flattenNavigation(navigation).map((item) => item.to);
        expect(paths).toContain('/accounting/receivables');
        expect(paths).toContain('/expense-categories');
        expect(paths).toContain('/admin/login-activity');
        expect(paths).toContain('/settings');
        expect(paths).toHaveLength(36);
    });

    it('shows everything when every permission is granted', () => {
        expect(filterNavigation(navigation, () => true)).toHaveLength(
            navigation.length,
        );
    });

    it('hides items without permission and empty sections', () => {
        const visible = filterNavigation(
            navigation,
            canWith(['dashboard.view', 'courses.view', 'attendance.view']),
        );

        expect(labels(visible)).toEqual([
            'Main',
            'Academic',
            'HR & Attendance',
        ]);
        const academic = visible.find(
            (section) => section.label === 'Academic',
        );
        expect(academic?.items.map((item) => item.label)).toEqual(['Courses']);
        expect(
            academic?.items[0]?.children?.map((child) => child.label),
        ).toEqual(['All Courses']);
        const hr = visible.find(
            (section) => section.label === 'HR & Attendance',
        );
        expect(hr?.items.map((item) => item.label)).toEqual([
            'Student Attendance',
            'Employee Attendance',
            'Attendance Reports',
        ]);
    });

    it('drops a group whose children are all hidden', () => {
        const visible = filterNavigation(
            navigation,
            canWith(['invoices.view']),
        );
        const finance = visible.find((section) => section.label === 'Finance');

        expect(finance?.items.map((item) => item.label)).toEqual(['Invoices']);
        expect(labels(visible)).toEqual(['Finance']);
    });

    it('limits statements to financial report permission', () => {
        const visible = filterNavigation(
            navigation,
            canWith(['financial_reports.view']),
        );
        const accounting = visible.find(
            (section) => section.label === 'Accounting',
        );

        expect(accounting?.items).toHaveLength(1);
        expect(accounting?.items[0]?.children).toHaveLength(9);
    });

    it('marks nested paths as active', () => {
        const courses: NavItem = { label: 'All Courses', to: '/courses' };
        const dashboard: NavItem = { label: 'Dashboard', to: '/', exact: true };
        const group: NavItem = {
            label: 'Expenses',
            children: [{ label: 'All Expenses', to: '/expenses' }],
        };

        expect(isNavItemActive(courses, '/courses')).toBe(true);
        expect(isNavItemActive(courses, '/courses/12/edit')).toBe(true);
        expect(isNavItemActive(courses, '/course-categories')).toBe(false);
        expect(isNavItemActive(dashboard, '/')).toBe(true);
        expect(isNavItemActive(dashboard, '/courses')).toBe(false);
        expect(isNavItemActive(group, '/expenses/5')).toBe(true);
        expect(isNavItemActive(group, '/expense-categories')).toBe(false);
    });

    it('searches permitted links by label, trail and keywords', () => {
        const links = flattenNavigation(
            filterNavigation(navigation, () => true),
        );

        expect(searchNavigation(links, 'trial')[0]?.to).toBe(
            '/accounting/trial-balance',
        );
        expect(searchNavigation(links, 'profit and loss')[0]?.to).toBe(
            '/accounting/income-statement',
        );
        expect(
            searchNavigation(links, 'expense categories').map(
                (item) => item.to,
            ),
        ).toContain('/expense-categories');
        expect(searchNavigation(links, 'zzz')).toEqual([]);
    });
});
