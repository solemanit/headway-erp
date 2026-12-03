<script setup lang="ts">
import { Inbox } from '@lucide/vue';
import type { Component } from 'vue';
import { cn } from '@/utils/cn';

/** <EmptyState title="No courses yet" description="Create your first course." :icon="BookOpen"><template #actions>…</template></EmptyState> */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        icon?: Component;
        compact?: boolean;
        class?: string;
    }>(),
    { icon: () => Inbox },
);
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-col items-center justify-center text-center',
                compact ? 'px-4 py-8' : 'px-6 py-14',
                $props.class,
            )
        "
    >
        <span
            :class="
                cn(
                    'flex items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400',
                    compact ? 'mb-3 size-12' : 'mb-4 size-16',
                )
            "
            aria-hidden="true"
        >
            <component :is="icon" :class="compact ? 'size-6' : 'size-8'" />
        </span>
        <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">
            {{ title }}
        </h3>
        <p
            v-if="description"
            class="mt-1 max-w-md text-sm text-gray-500 dark:text-gray-400"
        >
            {{ description }}
        </p>
        <div
            v-if="$slots.actions || $slots.default"
            class="mt-5 flex flex-wrap items-center justify-center gap-3"
        >
            <slot name="actions" />
            <slot />
        </div>
    </div>
</template>
