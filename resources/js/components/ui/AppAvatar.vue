<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { cn } from '@/utils/cn';
import { initials } from '@/utils/format';

/** <AppAvatar :src="user.avatar_url" :name="user.name" size="md" /> — falls back to coloured initials. */
const props = withDefaults(
    defineProps<{
        src?: string | null;
        name?: string | null;
        size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
        shape?: 'circle' | 'rounded';
        /** Presence dot. */
        status?: 'online' | 'offline' | 'busy' | null;
        /** Decorative avatars (next to a visible name) are hidden from screen readers. */
        decorative?: boolean;
        class?: string;
    }>(),
    { size: 'md', shape: 'circle' },
);

const failed = ref(false);
watch(
    () => props.src,
    () => {
        failed.value = false;
    },
);

const SIZES = {
    xs: 'size-6 text-[10px]',
    sm: 'size-8 text-theme-xs',
    md: 'size-10 text-sm',
    lg: 'size-14 text-base',
    xl: 'size-20 text-xl',
} as const;

const PALETTE = [
    'bg-brand-100 text-brand-700 dark:bg-brand-500/20 dark:text-brand-300',
    'bg-success-100 text-success-700 dark:bg-success-500/20 dark:text-success-300',
    'bg-warning-100 text-warning-700 dark:bg-warning-500/20 dark:text-warning-300',
    'bg-blue-light-100 text-blue-light-700 dark:bg-blue-light-500/20 dark:text-blue-light-300',
    'bg-orange-100 text-orange-700 dark:bg-orange-500/20 dark:text-orange-300',
    'bg-error-100 text-error-700 dark:bg-error-500/20 dark:text-error-300',
];

const colour = computed(() => {
    const text = props.name ?? '';
    let hash = 0;
    for (let index = 0; index < text.length; index += 1) {
        hash = (hash * 31 + text.charCodeAt(index)) >>> 0;
    }
    return PALETTE[hash % PALETTE.length];
});

const STATUS = {
    online: 'bg-success-500',
    offline: 'bg-gray-400',
    busy: 'bg-error-500',
} as const;
</script>

<template>
    <span
        :class="cn('relative inline-flex shrink-0', SIZES[size], props.class)"
        :role="decorative ? undefined : 'img'"
        :aria-label="decorative ? undefined : (name ?? 'User avatar')"
        :aria-hidden="decorative ? 'true' : undefined"
    >
        <img
            v-if="src && !failed"
            :src="src"
            alt=""
            :class="
                cn(
                    'size-full object-cover',
                    shape === 'circle' ? 'rounded-full' : 'rounded-lg',
                )
            "
            loading="lazy"
            @error="failed = true"
        />
        <span
            v-else
            :class="
                cn(
                    'flex size-full items-center justify-center font-semibold select-none',
                    shape === 'circle' ? 'rounded-full' : 'rounded-lg',
                    colour,
                )
            "
        >
            {{ initials(name) }}
        </span>
        <span
            v-if="status"
            :class="
                cn(
                    'absolute right-0 bottom-0 size-2.5 rounded-full ring-2 ring-white dark:ring-gray-900',
                    STATUS[status],
                )
            "
        />
    </span>
</template>
