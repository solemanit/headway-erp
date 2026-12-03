import { CalendarCheck, FileText, ReceiptText, UserRound } from '@lucide/vue';
import type { TabItem } from '@/components/ui/types';
import type { StudentAbilities, StudentSummary } from '@/types/students';

export type StudentTabKey = 'profile' | 'enrollments' | 'invoices' | 'payments';

type HistoryTab = Exclude<StudentTabKey, 'profile'>;

/** Ability hint (StudentResource `can`) and permission behind each history tab. */
const HISTORY_TABS: ReadonlyArray<{
    value: HistoryTab;
    label: string;
    ability: keyof StudentAbilities;
    permission: string;
}> = [
    {
        value: 'enrollments',
        label: 'Enrollments',
        ability: 'view_enrollments',
        permission: 'enrollments.view',
    },
    {
        value: 'invoices',
        label: 'Invoices',
        ability: 'view_invoices',
        permission: 'invoices.view',
    },
    {
        value: 'payments',
        label: 'Payments',
        ability: 'view_payments',
        permission: 'payments.view',
    },
];

const ICONS = {
    profile: UserRound,
    enrollments: CalendarCheck,
    invoices: FileText,
    payments: ReceiptText,
} as const;

/**
 * Whether a history tab is shown: the API's `can.view_*` hint (students.view +
 * the module's view permission) decides when present, else the permission.
 */
export function canSeeStudentTab(
    tab: HistoryTab,
    abilities: Partial<StudentAbilities> | null | undefined,
    can: (permission: string) => boolean,
): boolean {
    const definition = HISTORY_TABS.find((item) => item.value === tab);
    if (!definition) {
        return false;
    }
    const hint = abilities?.[definition.ability];

    return typeof hint === 'boolean' ? hint : can(definition.permission);
}

/** Tabs of the student profile page, filtered by permission. */
export function studentProfileTabs(
    student: {
        can?: Partial<StudentAbilities> | null;
        summary?: Pick<StudentSummary, 'enrollments_count'> | null;
    },
    can: (permission: string) => boolean,
): TabItem[] {
    const tabs: TabItem[] = [
        { value: 'profile', label: 'Profile', icon: ICONS.profile },
    ];
    for (const tab of HISTORY_TABS) {
        if (!canSeeStudentTab(tab.value, student.can, can)) {
            continue;
        }
        tabs.push({
            value: tab.value,
            label: tab.label,
            icon: ICONS[tab.value],
            badge:
                tab.value === 'enrollments' && student.summary
                    ? student.summary.enrollments_count
                    : undefined,
        });
    }

    return tabs;
}
