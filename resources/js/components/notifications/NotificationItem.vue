<script setup lang="ts">
import { computed } from 'vue';
import type { AppNotification } from '@/types/notifications';
import { cn } from '@/utils/cn';
import { formatDateTime, formatRelativeTime } from '@/utils/format';
import {
    NOTIFICATION_LEVEL_TONES,
    notificationIcon,
} from '@/utils/notificationIcons';

/** One notification row (icon, title, message, time, unread dot). */
const props = withDefaults(
    defineProps<{
        notification: AppNotification;
        compact?: boolean;
    }>(),
    {},
);

const icon = computed(() =>
    notificationIcon(
        props.notification.data.icon,
        props.notification.data.level,
    ),
);
const unread = computed(() => !props.notification.read_at);
</script>

<template>
    <div class="flex min-w-0 flex-1 items-start gap-3 text-left">
        <span
            :class="
                cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-full',
                    NOTIFICATION_LEVEL_TONES[notification.data.level],
                )
            "
            aria-hidden="true"
        >
            <component :is="icon" class="size-5" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="flex items-start gap-2">
                <span
                    :class="
                        cn(
                            'flex-1 text-sm',
                            unread
                                ? 'font-semibold text-gray-800 dark:text-white/90'
                                : 'font-medium text-gray-700 dark:text-gray-300',
                        )
                    "
                >
                    {{ notification.data.title }}
                </span>
                <span
                    v-if="unread"
                    class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-500"
                    aria-hidden="true"
                />
                <span v-if="unread" class="sr-only">(unread)</span>
            </span>
            <span
                v-if="notification.data.message"
                :class="
                    cn(
                        'mt-0.5 block text-sm text-gray-500 dark:text-gray-400',
                        compact && 'line-clamp-2',
                    )
                "
            >
                {{ notification.data.message }}
            </span>
            <time
                :datetime="notification.created_at"
                :title="formatDateTime(notification.created_at)"
                class="mt-1 block text-theme-xs text-gray-400 dark:text-gray-500"
            >
                {{ formatRelativeTime(notification.created_at) }}
            </time>
        </span>
    </div>
</template>
