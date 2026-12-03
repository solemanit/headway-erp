export type NotificationLevel = 'info' | 'success' | 'warning' | 'error';

/** Database notification payload (ARCHITECTURE §9). */
export interface NotificationPayload {
    title: string;
    message: string;
    /** SPA path to open, e.g. "/invoices/12". */
    url: string | null;
    /** Lucide icon name, e.g. "receipt". */
    icon: string | null;
    level: NotificationLevel;
}

export interface AppNotification {
    id: string;
    type: string | null;
    data: NotificationPayload;
    read_at: string | null;
    created_at: string;
}
