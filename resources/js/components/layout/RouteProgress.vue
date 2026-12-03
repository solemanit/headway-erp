<script setup lang="ts">
import { useRouteProgress } from '@/composables/useRouteProgress';

/** Slim top progress bar shown while a route (and its lazy chunk) loads. */
const { active, visible } = useRouteProgress();
</script>

<template>
    <div
        v-show="visible"
        class="pointer-events-none fixed inset-x-0 top-0 z-[100000] h-0.5 overflow-hidden bg-brand-100/60 transition-opacity duration-200 dark:bg-brand-500/20"
        :class="active ? 'opacity-100' : 'opacity-0'"
        aria-hidden="true"
        data-route-progress
    >
        <div
            class="h-full w-2/5 animate-progress-indeterminate bg-brand-500 shadow-[0_0_8px_var(--color-brand-400)]"
        />
    </div>
</template>
