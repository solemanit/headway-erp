<script setup lang="ts">
import { ArrowRight, FileChartColumn } from '@lucide/vue';
import type { Component } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import { cn } from '@/utils/cn';
import AppBadge from './AppBadge.vue';

/** Card for the reports catalogue: links to a report page. */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        icon?: Component;
        to: RouteLocationRaw;
        /** Small category label, e.g. "Finance". */
        category?: string;
        class?: string;
    }>(),
    { icon: () => FileChartColumn },
);

defineSlots<{ actions?(): unknown }>();
</script>

<template>
    <article
        :class="
            cn(
                'group relative flex flex-col rounded-2xl border border-gray-200 bg-white p-5 transition-shadow focus-within:shadow-theme-md hover:shadow-theme-md dark:border-gray-800 dark:bg-white/[0.03]',
                $props.class,
            )
        "
    >
        <div class="flex items-start justify-between gap-3">
            <span
                class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400"
                aria-hidden="true"
            >
                <component :is="icon" class="size-5" />
            </span>
            <AppBadge v-if="category" tone="gray">{{ category }}</AppBadge>
        </div>
        <h3
            class="mt-4 text-base font-semibold text-gray-800 dark:text-white/90"
        >
            <RouterLink
                :to="to"
                class="outline-hidden after:absolute after:inset-0 after:rounded-2xl focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-brand-500"
            >
                {{ title }}
            </RouterLink>
        </h3>
        <p
            v-if="description"
            class="mt-1 flex-1 text-sm text-gray-500 dark:text-gray-400"
        >
            {{ description }}
        </p>
        <div class="mt-4 flex items-center justify-between gap-2">
            <span
                class="inline-flex items-center gap-1 text-sm font-medium text-brand-500 dark:text-brand-400"
            >
                Open report
                <ArrowRight
                    class="size-4 transition-transform group-hover:translate-x-0.5"
                    aria-hidden="true"
                />
            </span>
            <div
                v-if="$slots.actions"
                class="relative z-10 flex items-center gap-2"
            >
                <slot name="actions" />
            </div>
        </div>
    </article>
</template>
