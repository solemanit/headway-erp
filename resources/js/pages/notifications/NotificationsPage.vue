<script setup lang="ts">
import { BellOff, Check, CheckCheck, RotateCcw, Trash } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { listNotifications } from '@/api/notifications';
import NotificationItem from '@/components/notifications/NotificationItem.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import { useNotificationsStore } from '@/stores/notifications';
import type { AppNotification } from '@/types/notifications';
import { cn } from '@/utils/cn';
import { safeInternalPath } from '@/utils/notificationIcons';

const router = useRouter();
const toast = useToast();
const store = useNotificationsStore();

const table = useTable<AppNotification, { unread_count?: number }>(
    (params, { signal }) => listNotifications(params, { signal }),
    { defaultFilters: { unread: null }, defaultPerPage: 15 },
);

const busyId = ref<string | null>(null);
const markingAll = ref(false);

const onlyUnread = computed(() => {
    const value = table.params.filter.unread;
    return value === true || value === 1 || value === '1' || value === 'true';
});

// Keep the header badge in sync with what this page knows.
watch(
    () => table.meta?.unread_count,
    (count) => {
        if (typeof count === 'number') {
            store.unreadCount = count;
        }
    },
);

function showUnread(value: boolean): void {
    table.setFilter('unread', value ? '1' : null);
}

async function markRead(notification: AppNotification): Promise<void> {
    if (notification.read_at || busyId.value) {
        return;
    }
    busyId.value = notification.id;
    try {
        await store.markRead(notification);
        await table.reload();
    } finally {
        busyId.value = null;
    }
}

async function remove(notification: AppNotification): Promise<void> {
    if (busyId.value) {
        return;
    }
    busyId.value = notification.id;
    try {
        await store.remove(notification);
        toast.success('Notification deleted.');
        await table.reload();
    } finally {
        busyId.value = null;
    }
}

async function markAllRead(): Promise<void> {
    markingAll.value = true;
    try {
        await store.markAllRead();
        toast.success('All notifications marked as read.');
        await table.reload();
    } finally {
        markingAll.value = false;
    }
}

async function open(notification: AppNotification): Promise<void> {
    const target = safeInternalPath(notification.data.url);
    if (!notification.read_at) {
        try {
            await store.markRead(notification);
        } catch {
            // Opening the link matters more than the read flag.
        }
    }
    if (target) {
        await router.push(target);
    } else {
        await table.reload();
    }
}
</script>

<template>
    <div>
        <PageHeader
            title="Notifications"
            description="Approvals, payments, reminders and other updates for your account."
        >
            <template #actions>
                <AppButton
                    variant="outline"
                    :icon="CheckCheck"
                    :loading="markingAll"
                    :disabled="store.unreadCount === 0"
                    @click="markAllRead"
                >
                    Mark all as read
                </AppButton>
            </template>
        </PageHeader>

        <AppCard padding="none">
            <template #header>
                <div
                    class="flex w-full flex-wrap items-center justify-between gap-3"
                >
                    <div
                        class="inline-flex rounded-xl bg-gray-100 p-1 dark:bg-gray-900"
                        role="group"
                        aria-label="Filter notifications"
                    >
                        <button
                            type="button"
                            :aria-pressed="!onlyUnread ? 'true' : 'false'"
                            :class="
                                cn(
                                    'rounded-lg px-3 py-1.5 text-sm font-medium transition-colors',
                                    !onlyUnread
                                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-800 dark:text-white'
                                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200',
                                )
                            "
                            @click="showUnread(false)"
                        >
                            All
                        </button>
                        <button
                            type="button"
                            :aria-pressed="onlyUnread ? 'true' : 'false'"
                            :class="
                                cn(
                                    'inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors',
                                    onlyUnread
                                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-800 dark:text-white'
                                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200',
                                )
                            "
                            @click="showUnread(true)"
                        >
                            Unread
                            <span
                                v-if="store.unreadCount > 0"
                                class="rounded-full bg-brand-500 px-1.5 py-0.5 text-[10px] leading-none font-semibold text-white"
                            >
                                {{ store.unreadCount }}
                            </span>
                        </button>
                    </div>
                    <AppButton
                        variant="ghost"
                        size="sm"
                        :icon="RotateCcw"
                        :loading="table.loading"
                        @click="table.reload()"
                    >
                        Refresh
                    </AppButton>
                </div>
            </template>

            <div
                v-if="table.initialLoading && table.loading"
                class="divide-y divide-gray-100 dark:divide-gray-800"
                aria-busy="true"
            >
                <div
                    v-for="index in 5"
                    :key="index"
                    class="flex gap-3 px-5 py-4 sm:px-6"
                >
                    <SkeletonBlock rounded="full" class="size-10 shrink-0" />
                    <SkeletonBlock :lines="2" class="flex-1" />
                </div>
            </div>

            <EmptyState
                v-else-if="table.error"
                title="Unable to load notifications"
                :description="table.error.message"
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="RotateCcw"
                    @click="table.reload()"
                    >Retry</AppButton
                >
            </EmptyState>

            <EmptyState
                v-else-if="table.rows.length === 0"
                :icon="BellOff"
                :title="
                    onlyUnread
                        ? 'No unread notifications'
                        : 'No notifications yet'
                "
                :description="
                    onlyUnread
                        ? 'You have read everything. Nice work!'
                        : 'Updates about approvals, payments and reminders will appear here.'
                "
            />

            <ul
                v-else
                class="divide-y divide-gray-100 dark:divide-gray-800"
                :class="table.loading && 'opacity-60'"
            >
                <li
                    v-for="notification in table.rows"
                    :key="notification.id"
                    :class="
                        cn(
                            'flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:px-6',
                            !notification.read_at &&
                                'bg-brand-25/60 dark:bg-brand-500/[0.04]',
                        )
                    "
                >
                    <button
                        type="button"
                        class="flex min-w-0 flex-1 rounded-lg text-left"
                        :aria-label="`Open: ${notification.data.title}`"
                        @click="open(notification)"
                    >
                        <NotificationItem :notification="notification" />
                    </button>
                    <div
                        class="flex shrink-0 items-center gap-1 self-end sm:self-start"
                    >
                        <AppButton
                            v-if="!notification.read_at"
                            variant="ghost"
                            size="sm"
                            :icon="Check"
                            :disabled="busyId !== null"
                            :loading="busyId === notification.id"
                            aria-label="Mark as read"
                            @click="markRead(notification)"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            :icon="Trash"
                            :disabled="busyId !== null"
                            aria-label="Delete notification"
                            class="hover:text-error-600 dark:hover:text-error-400"
                            @click="remove(notification)"
                        />
                    </div>
                </li>
            </ul>

            <template v-if="table.meta && table.meta.total > 0" #footer>
                <AppPagination
                    class="-mx-5 -my-4 sm:-mx-6"
                    :meta="table.meta"
                    :disabled="table.loading"
                    @page-change="table.setPage"
                    @per-page-change="table.setPerPage"
                />
            </template>
        </AppCard>
    </div>
</template>
