import {
    Banknote,
    BookOpen,
    CalendarClock,
    FileChartColumn,
    FileText,
    GraduationCap,
    IdCard,
    Layers,
    NotebookPen,
    Receipt,
    Scale,
    UserCheck,
    UserPlus,
    type LucideIcon,
} from '@lucide/vue';
import type { StatusTone } from '@/utils/status';

export interface QuickAction {
    title: string;
    description: string;
    to: string;
    icon: LucideIcon;
    /** Required permission(s), any of. */
    permission: string | string[];
    tone: StatusTone;
}

/** Dashboard shortcuts to the module paths of ARCHITECTURE §12.3. */
export const quickActions: QuickAction[] = [
    {
        title: 'New enrollment',
        description: 'Enroll a student in one or more courses',
        to: '/enrollments/create',
        icon: UserPlus,
        permission: 'enrollments.create',
        tone: 'brand',
    },
    {
        title: 'Register student',
        description: 'Add a new student profile',
        to: '/students/create',
        icon: GraduationCap,
        permission: 'students.create',
        tone: 'info',
    },
    {
        title: 'Collect payment',
        description: 'Find an invoice and record a payment',
        to: '/invoices',
        icon: Banknote,
        permission: 'payments.create',
        tone: 'success',
    },
    {
        title: 'Installments due',
        description: 'Review upcoming and overdue installments',
        to: '/installments',
        icon: CalendarClock,
        permission: 'installments.view',
        tone: 'warning',
    },
    {
        title: 'Invoices',
        description: 'Track billed, paid and outstanding fees',
        to: '/invoices',
        icon: FileText,
        permission: 'invoices.view',
        tone: 'gray',
    },
    {
        title: 'Record expense',
        description: 'Submit an expense for approval',
        to: '/expenses/create',
        icon: Receipt,
        permission: 'expenses.create',
        tone: 'error',
    },
    {
        title: 'New voucher',
        description: 'Create a journal, payment or receipt voucher',
        to: '/accounting/vouchers/create',
        icon: NotebookPen,
        permission: 'journal_entries.create',
        tone: 'brand',
    },
    {
        title: 'Trial balance',
        description: 'Check that the books balance',
        to: '/accounting/trial-balance',
        icon: Scale,
        permission: 'financial_reports.view',
        tone: 'info',
    },
    {
        title: 'Take attendance',
        description: "Mark today's attendance for a batch",
        to: '/attendance/students',
        icon: UserCheck,
        permission: 'attendance.create',
        tone: 'success',
    },
    {
        title: 'Add course',
        description: 'Publish a new course with fees and modules',
        to: '/courses/create',
        icon: BookOpen,
        permission: 'courses.create',
        tone: 'warning',
    },
    {
        title: 'Create batch',
        description: 'Schedule a new class batch',
        to: '/batches/create',
        icon: Layers,
        permission: 'batches.create',
        tone: 'gray',
    },
    {
        title: 'Add employee',
        description: 'Onboard staff or an instructor',
        to: '/hr/employees/create',
        icon: IdCard,
        permission: 'employees.create',
        tone: 'brand',
    },
    {
        title: 'Reports',
        description: 'Analytics and exportable reports',
        to: '/reports',
        icon: FileChartColumn,
        permission: 'reports.view',
        tone: 'info',
    },
];
