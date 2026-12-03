import { useDocumentVisibility, useIntervalFn } from '@vueuse/core';
import { defineStore } from 'pinia';
import { computed, ref, watch } from 'vue';
import * as notificationsApi from '@/api/notifications';
import type { AppNotification } from '@/types/notifications';
import { useAuthStore } from './auth';

export const NOTIFICATION_POLL_INTERVAL = 60_000;
const RECENT_LIMIT = 5;

export const useNotificationsStore = defineStore('notifications', () => {
    const auth = useAuthStore();
    const visibility = useDocumentVisibility();

    const unreadCount = ref(0);
    const recent = ref<AppNotification[]>([]);
    const loadingRecent = ref(false);
    const recentLoaded = ref(false);

    const enabled = computed(
        () => auth.isAuthenticated && auth.can('notifications.view'),
    );

    async function refreshUnreadCount(): Promise<void> {
        if (!enabled.value) {
            return;
        }
        try {
            const count = await notificationsApi.fetchUnreadCount({
                silent: true,
            });
            const increased = count > unreadCount.value;
            unreadCount.value = count;
            if (increased && recentLoaded.value) {
                await fetchRecent();
            }
        } catch {
            // Polling failures are silent; the next tick retries.
        }
    }

    async function fetchRecent(): Promise<void> {
        if (!enabled.value) {
            return;
        }
        loadingRecent.value = true;
        try {
            const response = await notificationsApi.listNotifications(
                { page: 1, per_page: RECENT_LIMIT },
                { silent: true },
            );
            recent.value = response.data;
            recentLoaded.value = true;
        } catch {
            // Keep the previous list; the dropdown shows what it has.
        } finally {
            loadingRecent.value = false;
        }
    }

    function applyRead(id: string): void {
        const now = new Date().toISOString();
        let changed = false;
        recent.value = recent.value.map((item) => {
            if (item.id === id && !item.read_at) {
                changed = true;
                return { ...item, read_at: now };
            }
            return item;
        });
        if (changed) {
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }
    }

    async function markRead(
        notification: AppNotification | string,
    ): Promise<void> {
        const id =
            typeof notification === 'string' ? notification : notification.id;
        const wasUnread =
            typeof notification === 'string'
                ? recent.value.some((item) => item.id === id && !item.read_at)
                : !notification.read_at;
        await notificationsApi.markNotificationRead(id);
        if (recent.value.some((item) => item.id === id)) {
            applyRead(id);
        } else if (wasUnread) {
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }
    }

    async function markAllRead(): Promise<void> {
        await notificationsApi.markAllNotificationsRead();
        const now = new Date().toISOString();
        recent.value = recent.value.map((item) =>
            item.read_at ? item : { ...item, read_at: now },
        );
        unreadCount.value = 0;
    }

    async function remove(notification: AppNotification): Promise<void> {
        await notificationsApi.deleteNotification(notification.id);
        recent.value = recent.value.filter(
            (item) => item.id !== notification.id,
        );
        if (!notification.read_at) {
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }
    }

    function reset(): void {
        unreadCount.value = 0;
        recent.value = [];
        recentLoaded.value = false;
    }

    const poller = useIntervalFn(
        () => void refreshUnreadCount(),
        NOTIFICATION_POLL_INTERVAL,
        {
            immediate: false,
        },
    );

    const shouldPoll = computed(
        () => enabled.value && visibility.value === 'visible',
    );

    watch(
        shouldPoll,
        (active) => {
            if (active) {
                void refreshUnreadCount();
                poller.resume();
            } else {
                poller.pause();
            }
        },
        { immediate: true },
    );

    watch(
        () => auth.isAuthenticated,
        (signedIn) => {
            if (!signedIn) {
                reset();
            }
        },
    );

    return {
        unreadCount,
        recent,
        loadingRecent,
        recentLoaded,
        enabled,
        refreshUnreadCount,
        fetchRecent,
        markRead,
        markAllRead,
        remove,
        reset,
    };
});
