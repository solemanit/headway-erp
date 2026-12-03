<script setup lang="ts">
import { cn } from '@/utils/cn';

/**
 * Loading placeholder. <SkeletonBlock class="h-6 w-40" /> or <SkeletonBlock :lines="3" />
 */
withDefaults(
    defineProps<{
        /** Render N text lines (last one shorter). */
        lines?: number;
        rounded?: 'sm' | 'md' | 'lg' | 'xl' | 'full';
        class?: string;
    }>(),
    { lines: 0, rounded: 'md' },
);

const ROUNDED = {
    sm: 'rounded-sm',
    md: 'rounded-md',
    lg: 'rounded-lg',
    xl: 'rounded-xl',
    full: 'rounded-full',
} as const;
</script>

<template>
    <div
        v-if="lines > 0"
        :class="cn('space-y-2', $props.class)"
        aria-hidden="true"
    >
        <div
            v-for="line in lines"
            :key="line"
            :class="
                cn(
                    'h-3.5 animate-pulse bg-gray-200 dark:bg-gray-800',
                    ROUNDED[rounded],
                    line === lines && lines > 1 ? 'w-3/5' : 'w-full',
                )
            "
        />
    </div>
    <div
        v-else
        :class="
            cn(
                'h-4 w-full animate-pulse bg-gray-200 dark:bg-gray-800',
                ROUNDED[rounded],
                $props.class,
            )
        "
        aria-hidden="true"
        data-testid="skeleton"
    />
</template>
