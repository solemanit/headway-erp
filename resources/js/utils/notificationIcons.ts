import {
    Banknote,
    Bell,
    BookOpen,
    Calendar,
    CalendarClock,
    CircleCheck,
    CircleX,
    ClipboardList,
    Clock,
    CreditCard,
    FileText,
    GraduationCap,
    Info,
    Mail,
    Percent,
    Receipt,
    ShieldCheck,
    TriangleExclamationPoint,
    UserPlus,
    Users,
    Wallet,
    type LucideIcon,
} from '@lucide/vue';
import type { NotificationLevel } from '@/types/notifications';

/**
 * Notifications carry a lucide icon *name* (§9). Only a curated set is bundled
 * (importing every icon would defeat tree-shaking); unknown names fall back to
 * an icon for the notification level.
 */
const ICONS: Record<string, LucideIcon> = {
    bell: Bell,
    receipt: Receipt,
    'file-text': FileText,
    invoice: FileText,
    banknote: Banknote,
    wallet: Wallet,
    'credit-card': CreditCard,
    calendar: Calendar,
    'calendar-clock': CalendarClock,
    clock: Clock,
    'alarm-clock': Clock,
    'user-plus': UserPlus,
    users: Users,
    'graduation-cap': GraduationCap,
    'book-open': BookOpen,
    'clipboard-list': ClipboardList,
    percent: Percent,
    'badge-percent': Percent,
    mail: Mail,
    'shield-check': ShieldCheck,
    'circle-check': CircleCheck,
    'check-circle': CircleCheck,
    'circle-x': CircleX,
    'x-circle': CircleX,
    'triangle-alert': TriangleExclamationPoint,
    'alert-triangle': TriangleExclamationPoint,
    info: Info,
};

const LEVEL_ICONS: Record<NotificationLevel, LucideIcon> = {
    info: Info,
    success: CircleCheck,
    warning: TriangleExclamationPoint,
    error: CircleX,
};

export function notificationIcon(
    name: string | null | undefined,
    level: NotificationLevel,
): LucideIcon {
    return (
        (name ? ICONS[name.toLowerCase()] : undefined) ??
        LEVEL_ICONS[level] ??
        Bell
    );
}

export const NOTIFICATION_LEVEL_TONES: Record<NotificationLevel, string> = {
    info: 'bg-blue-light-50 text-blue-light-600 dark:bg-blue-light-500/15 dark:text-blue-light-400',
    success:
        'bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500',
    warning:
        'bg-warning-50 text-warning-600 dark:bg-warning-500/15 dark:text-orange-400',
    error: 'bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-500',
};

/** Only internal SPA paths are followed ("/invoices/12"); anything else is ignored. */
export function safeInternalPath(
    url: string | null | undefined,
): string | null {
    if (!url) {
        return null;
    }
    if (url.startsWith('/') && !url.startsWith('//')) {
        return url;
    }
    try {
        const parsed = new URL(url, window.location.origin);
        if (parsed.origin === window.location.origin) {
            return `${parsed.pathname}${parsed.search}${parsed.hash}`;
        }
    } catch {
        return null;
    }
    return null;
}
