<script setup lang="ts">
import { Bell, CheckCheck } from '@lucide/vue';
import {
    PopoverClose,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import NotificationItem from '@/components/notifications/NotificationItem.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { useNotificationsStore } from '@/stores/notifications';
import type { AppNotification } from '@/types/notifications';
import { safeInternalPath } from '@/utils/notificationIcons';

/** Header bell: unread badge (polled every 60 s), latest 5, mark all read, link to /notifications. */
const store = useNotificationsStore();
const router = useRouter();
const open = ref(false);
const markingAll = ref(false);

const badge = computed(() =>
    store.unreadCount > 9 ? '9+' : String(store.unreadCount),
);
const label = computed(() =>
    store.unreadCount > 0
        ? `Notifications, ${store.unreadCount} unread`
        : 'Notifications',
);

watch(open, (isOpen) => {
    if (isOpen) {
        void store.fetchRecent();
    }
});

async function openNotification(notification: AppNotification): Promise<void> {
    open.value = false;
    if (!notification.read_at) {
        try {
            await store.markRead(notification);
        } catch {
            // Navigation still happens; the read state syncs on the next poll.
        }
    }
    const target = safeInternalPath(notification.data.url);
    if (target) {
        await router.push(target);
    }
}

async function markAllRead(): Promise<void> {
    markingAll.value = true;
    try {
        await store.markAllRead();
    } finally {
        markingAll.value = false;
    }
}
</script>

<template>
    <PopoverRoot v-if="store.enabled" v-model:open="open">
        <PopoverTrigger
            class="relative flex size-11 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 data-[state=open]:bg-gray-100 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white dark:data-[state=open]:bg-gray-800"
            :aria-label="label"
        >
            <Bell class="size-5" aria-hidden="true" />
            <span
                v-if="store.unreadCount > 0"
                class="absolute -top-0.5 -right-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-orange-500 px-1 text-[10px] leading-none font-semibold text-white ring-2 ring-white dark:ring-gray-900"
                aria-hidden="true"
                data-testid="unread-badge"
            >
                {{ badge }}
            </span>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="end"
                :side-offset="12"
                :collision-padding="12"
                class="z-[99999] flex w-[min(calc(100vw-1.5rem),360px)] flex-col rounded-2xl border border-gray-200 bg-white p-3 shadow-theme-lg outline-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 dark:border-gray-800 dark:bg-gray-dark"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-gray-100 px-2 pb-3 dark:border-gray-800"
                >
                    <h2
                        class="text-lg font-semibold text-gray-800 dark:text-white/90"
                    >
                        Notifications
                    </h2>
                    <button
                        v-if="store.unreadCount > 0"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-theme-xs font-medium text-brand-500 hover:bg-brand-50 disabled:opacity-50 dark:text-brand-400 dark:hover:bg-brand-500/10"
                        :disabled="markingAll"
                        @click="markAllRead"
                    >
                        <CheckCheck class="size-4" aria-hidden="true" />
                        Mark all as read
                    </button>
                </div>

                <div
                    class="-mx-1 custom-scrollbar max-h-[360px] overflow-y-auto px-1 py-2"
                >
                    <div
                        v-if="store.loadingRecent && !store.recentLoaded"
                        class="space-y-4 p-2"
                    >
                        <div v-for="index in 3" :key="index" class="flex gap-3">
                            <SkeletonBlock
                                rounded="full"
                                class="size-10 shrink-0"
                            />
                            <SkeletonBlock :lines="2" class="flex-1" />
                        </div>
                    </div>
                    <p
                        v-else-if="store.recent.length === 0"
                        class="px-3 py-10 text-center text-sm text-gray-500 dark:text-gray-400"
                    >
                        You're all caught up — no notifications yet.
                    </p>
                    <ul v-else class="flex flex-col gap-0.5">
                        <li
                            v-for="notification in store.recent"
                            :key="notification.id"
                        >
                            <button
                                type="button"
                                class="flex w-full rounded-lg p-2.5 transition-colors hover:bg-gray-100 dark:hover:bg-white/5"
                                @click="openNotification(notification)"
                            >
                                <NotificationItem
                                    :notification="notification"
                                    compact
                                />
                            </button>
                        </li>
                    </ul>
                </div>

                <PopoverClose as-child>
                    <RouterLink
                        to="/notifications"
                        class="mt-1 flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-white/5"
                    >
                        View all notifications
                    </RouterLink>
                </PopoverClose>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
