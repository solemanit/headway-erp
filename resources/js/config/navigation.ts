import {
    Activity,
    BookOpen,
    BookText,
    Building,
    CalendarCheck,
    CalendarClock,
    CalendarRange,
    ChartLine,
    ClipboardCheck,
    ClipboardList,
    FileChartColumn,
    FileText,
    GraduationCap,
    IdCard,
    Banknote,
    Layers,
    LayoutDashboard,
    Network,
    NotebookPen,
    Receipt,
    ScrollText,
    Settings,
    ShieldCheck,
    UserCheck,
    Users,
    type LucideIcon,
} from '@lucide/vue';
import type { PermissionInput } from '@/stores/auth';

export interface NavItem {
    label: string;
    /** Route path (exact paths from ARCHITECTURE §12.3). Omitted for groups. */
    to?: string;
    icon?: LucideIcon;
    /** Required permission(s); an array means "any of". */
    permission?: string | string[];
    /** Nested items (one level). */
    children?: NavItem[];
    /** Only active on an exact path match (used for "/"). */
    exact?: boolean;
    /** Extra words for the quick-navigation search. */
    keywords?: string[];
}

export interface NavSection {
    label: string;
    items: NavItem[];
}

/** Complete sidebar definition (ARCHITECTURE §12.3). */
export const navigation: NavSection[] = [
    {
        label: 'Main',
        items: [
            {
                label: 'Dashboard',
                to: '/',
                icon: LayoutDashboard,
                permission: 'dashboard.view',
                exact: true,
                keywords: ['home', 'overview'],
            },
        ],
    },
    {
        label: 'Academic',
        items: [
            {
                label: 'Courses',
                icon: BookOpen,
                children: [
                    {
                        label: 'All Courses',
                        to: '/courses',
                        permission: 'courses.view',
                        keywords: ['course list'],
                    },
                    {
                        label: 'Categories',
                        to: '/course-categories',
                        permission: 'course_categories.view',
                        keywords: ['course categories'],
                    },
                    {
                        label: 'Promotions',
                        to: '/promotions',
                        permission: 'promotions.view',
                        keywords: ['discount', 'promo code', 'coupon'],
                    },
                ],
            },
            {
                label: 'Batches',
                to: '/batches',
                icon: Layers,
                permission: 'batches.view',
                keywords: ['class', 'schedule', 'session'],
            },
        ],
    },
    {
        label: 'Students',
        items: [
            {
                label: 'Students',
                to: '/students',
                icon: GraduationCap,
                permission: 'students.view',
                keywords: ['learners', 'admission'],
            },
            {
                label: 'Enrollments',
                to: '/enrollments',
                icon: ClipboardList,
                permission: 'enrollments.view',
                keywords: ['admission', 'enrol', 'register'],
            },
        ],
    },
    {
        label: 'Finance',
        items: [
            {
                label: 'Invoices',
                to: '/invoices',
                icon: FileText,
                permission: 'invoices.view',
                keywords: ['billing', 'fees', 'dues'],
            },
            {
                label: 'Payments',
                to: '/payments',
                icon: Banknote,
                permission: 'payments.view',
                keywords: ['collections', 'receipts', 'money received'],
            },
            {
                label: 'Installments',
                to: '/installments',
                icon: CalendarClock,
                permission: 'installments.view',
                keywords: ['due', 'overdue', 'emi', 'reminders'],
            },
            {
                label: 'Expenses',
                icon: Receipt,
                children: [
                    {
                        label: 'All Expenses',
                        to: '/expenses',
                        permission: 'expenses.view',
                        keywords: ['costs', 'spending', 'bills'],
                    },
                    {
                        label: 'Categories',
                        to: '/expense-categories',
                        permission: 'expense_categories.view',
                        keywords: ['expense categories'],
                    },
                ],
            },
        ],
    },
    {
        label: 'Accounting',
        items: [
            {
                label: 'Chart of Accounts',
                to: '/accounting/accounts',
                icon: BookText,
                permission: 'accounts.view',
                keywords: ['ledger accounts', 'coa'],
            },
            {
                label: 'Vouchers',
                to: '/accounting/vouchers',
                icon: NotebookPen,
                permission: 'journal_entries.view',
                keywords: ['journal', 'journal entries', 'jv'],
            },
            {
                label: 'Periods',
                to: '/accounting/periods',
                icon: CalendarRange,
                permission: 'accounting_periods.view',
                keywords: ['accounting periods', 'fiscal year', 'close month'],
            },
            {
                label: 'Statements',
                icon: ChartLine,
                children: [
                    {
                        label: 'General Ledger',
                        to: '/accounting/ledger',
                        permission: 'financial_reports.view',
                        keywords: ['ledger'],
                    },
                    {
                        label: 'Trial Balance',
                        to: '/accounting/trial-balance',
                        permission: 'financial_reports.view',
                    },
                    {
                        label: 'Cash Book',
                        to: '/accounting/cash-book',
                        permission: 'financial_reports.view',
                    },
                    {
                        label: 'Bank Book',
                        to: '/accounting/bank-book',
                        permission: 'financial_reports.view',
                    },
                    {
                        label: 'Income Statement',
                        to: '/accounting/income-statement',
                        permission: 'financial_reports.view',
                        keywords: ['profit and loss', 'p&l'],
                    },
                    {
                        label: 'Balance Sheet',
                        to: '/accounting/balance-sheet',
                        permission: 'financial_reports.view',
                    },
                    {
                        label: 'Cash Flow',
                        to: '/accounting/cash-flow',
                        permission: 'financial_reports.view',
                    },
                    {
                        label: 'Receivables',
                        to: '/accounting/receivables',
                        permission: 'financial_reports.view',
                        keywords: ['accounts receivable', 'aging'],
                    },
                    {
                        label: 'Payables',
                        to: '/accounting/payables',
                        permission: 'financial_reports.view',
                        keywords: ['accounts payable', 'vendors'],
                    },
                ],
            },
        ],
    },
    {
        label: 'HR & Attendance',
        items: [
            {
                label: 'Employees',
                to: '/hr/employees',
                icon: IdCard,
                permission: 'employees.view',
                keywords: ['staff', 'instructors', 'teachers'],
            },
            {
                label: 'Departments',
                to: '/hr/departments',
                icon: Building,
                permission: 'departments.view',
            },
            {
                label: 'Designations',
                to: '/hr/designations',
                icon: Network,
                permission: 'designations.view',
                keywords: ['positions', 'job titles'],
            },
            {
                label: 'Student Attendance',
                to: '/attendance/students',
                icon: UserCheck,
                permission: 'attendance.view',
                keywords: ['roll call', 'present', 'absent'],
            },
            {
                label: 'Employee Attendance',
                to: '/attendance/employees',
                icon: CalendarCheck,
                permission: 'attendance.view',
                keywords: ['staff attendance'],
            },
            {
                label: 'Attendance Reports',
                to: '/attendance/reports',
                icon: ClipboardCheck,
                permission: 'attendance.view',
                keywords: ['monthly attendance'],
            },
        ],
    },
    {
        label: 'Reports',
        items: [
            {
                label: 'Reports & Analytics',
                to: '/reports',
                icon: FileChartColumn,
                permission: 'reports.view',
                keywords: ['analytics', 'statistics', 'summary'],
            },
        ],
    },
    {
        label: 'Administration',
        items: [
            {
                label: 'Users',
                to: '/admin/users',
                icon: Users,
                permission: 'users.view',
                keywords: ['accounts', 'staff logins'],
            },
            {
                label: 'Roles & Permissions',
                to: '/admin/roles',
                icon: ShieldCheck,
                permission: 'roles.view',
                keywords: ['access control', 'rbac'],
            },
            {
                label: 'Audit Logs',
                to: '/admin/audit-logs',
                icon: ScrollText,
                permission: 'audit_logs.view',
                keywords: ['history', 'activity trail'],
            },
            {
                label: 'Login Activity',
                to: '/admin/login-activity',
                icon: Activity,
                permission: 'audit_logs.view',
                keywords: ['sign in history', 'security'],
            },
            {
                label: 'Settings',
                to: '/settings',
                icon: Settings,
                permission: 'settings.view',
                keywords: ['configuration', 'institute', 'preferences'],
            },
        ],
    },
];

export type PermissionChecker = (permission: PermissionInput) => boolean;

/**
 * Remove items the user may not see. A group is kept only when at least one
 * child is visible; a section is kept only when it has a visible item.
 */
export function filterNavigation(
    sections: readonly NavSection[],
    can: PermissionChecker,
): NavSection[] {
    const visibleItem = (item: NavItem): NavItem | null => {
        if (item.children && item.children.length > 0) {
            if (item.permission && !can(item.permission)) {
                return null;
            }
            const children = item.children
                .map(visibleItem)
                .filter((child): child is NavItem => child !== null);
            return children.length > 0 ? { ...item, children } : null;
        }
        if (!item.to) {
            return null;
        }
        return can(item.permission) ? item : null;
    };

    return sections
        .map((section) => ({
            ...section,
            items: section.items
                .map(visibleItem)
                .filter((item): item is NavItem => item !== null),
        }))
        .filter((section) => section.items.length > 0);
}

/** Is a navigation link active for the given path (nested paths included)? */
export function isNavItemActive(item: NavItem, path: string): boolean {
    if (item.children?.length) {
        return item.children.some((child) => isNavItemActive(child, path));
    }
    if (!item.to) {
        return false;
    }
    const normalized = path.length > 1 ? path.replace(/\/+$/, '') : path;
    if (item.exact || item.to === '/') {
        return normalized === item.to;
    }

    return normalized === item.to || normalized.startsWith(`${item.to}/`);
}

export interface FlatNavItem {
    label: string;
    to: string;
    icon?: LucideIcon;
    /** "Finance › Expenses" — where the item lives in the sidebar. */
    trail: string;
    keywords: string[];
}

/** Flatten (already filtered) sections into searchable leaf links. */
export function flattenNavigation(
    sections: readonly NavSection[],
): FlatNavItem[] {
    const result: FlatNavItem[] = [];
    for (const section of sections) {
        for (const item of section.items) {
            if (item.children?.length) {
                for (const child of item.children) {
                    if (child.to) {
                        result.push({
                            label:
                                child.label === 'Categories'
                                    ? `${item.label} Categories`
                                    : child.label,
                            to: child.to,
                            icon: child.icon ?? item.icon,
                            trail: `${section.label} › ${item.label}`,
                            keywords: child.keywords ?? [],
                        });
                    }
                }
            } else if (item.to) {
                result.push({
                    label: item.label,
                    to: item.to,
                    icon: item.icon,
                    trail: section.label,
                    keywords: item.keywords ?? [],
                });
            }
        }
    }

    return result;
}

/** Case-insensitive search over labels, trails and keywords; label prefix matches rank first. */
export function searchNavigation(
    items: readonly FlatNavItem[],
    term: string,
): FlatNavItem[] {
    const query = term.trim().toLowerCase();
    if (query === '') {
        return [...items];
    }
    const words = query.split(/\s+/);

    return items
        .map((item) => {
            const label = item.label.toLowerCase();
            const haystack = [
                label,
                item.trail.toLowerCase(),
                ...item.keywords.map((k) => k.toLowerCase()),
            ].join(' ');
            if (!words.every((word) => haystack.includes(word))) {
                return null;
            }
            const score = label.startsWith(query)
                ? 0
                : label.includes(query)
                  ? 1
                  : 2;
            return { item, score };
        })
        .filter(
            (entry): entry is { item: FlatNavItem; score: number } =>
                entry !== null,
        )
        .sort(
            (a, b) =>
                a.score - b.score || a.item.label.localeCompare(b.item.label),
        )
        .map((entry) => entry.item);
}
