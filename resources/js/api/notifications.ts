import type { AxiosRequestConfig } from 'axios';
import type {
    AppNotification,
    NotificationLevel,
    NotificationPayload,
} from '@/types/notifications';
import { del, get, getPaginated, post } from './http';
import type { ListParams, MessageResponse, Paginated } from './types';

const LEVELS: NotificationLevel[] = ['info', 'success', 'warning', 'error'];

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function text(value: unknown): string | null {
    return typeof value === 'string' && value !== '' ? value : null;
}

/**
 * Normalise a notification resource. Works with the Laravel standard shape
 * (`{ id, type, data: {...}, read_at, created_at }`) and with resources that
 * flatten the payload onto the root.
 */
export function normalizeNotification(raw: unknown): AppNotification {
    const source = isRecord(raw) ? raw : {};
    const payload = isRecord(source.data) ? source.data : source;
    const level = text(payload.level) as NotificationLevel | null;

    const data: NotificationPayload = {
        title: text(payload.title) ?? 'Notification',
        message: text(payload.message) ?? '',
        url: text(payload.url),
        icon: text(payload.icon),
        level: level && LEVELS.includes(level) ? level : 'info',
    };

    return {
        id:
            typeof source.id === 'string' || typeof source.id === 'number'
                ? String(source.id)
                : '',
        type: text(source.type),
        data,
        read_at: text(source.read_at),
        created_at: text(source.created_at) ?? new Date().toISOString(),
    };
}

export interface NotificationListParams extends ListParams {
    filter?: { unread?: boolean | null };
}

export async function listNotifications(
    params: NotificationListParams = {},
    config: AxiosRequestConfig = {},
): Promise<Paginated<AppNotification>> {
    const response = await getPaginated<unknown>(
        '/notifications',
        params,
        config,
    );

    return { ...response, data: response.data.map(normalizeNotification) };
}

/** Unread counter; accepts `{ count }`, `{ unread_count }`, `{ unread }` or a bare number. */
export async function fetchUnreadCount(
    config: AxiosRequestConfig = {},
): Promise<number> {
    const response = await get<unknown>(
        '/notifications/unread-count',
        undefined,
        config,
    );
    const data = response.data;
    if (typeof data === 'number') {
        return data;
    }
    if (isRecord(data)) {
        const value = data.count ?? data.unread_count ?? data.unread;
        if (typeof value === 'number') {
            return value;
        }
    }

    return 0;
}

export function markNotificationRead(id: string): Promise<MessageResponse> {
    return post(`/notifications/${encodeURIComponent(id)}/read`);
}

export function markAllNotificationsRead(): Promise<MessageResponse> {
    return post('/notifications/read-all');
}

export function deleteNotification(id: string): Promise<MessageResponse> {
    return del(`/notifications/${encodeURIComponent(id)}`);
}
