<script setup lang="ts">
import { ChevronRight, House } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import type { BreadcrumbItem } from '@/composables/useBreadcrumbs';

/** Breadcrumb trail; the last item is the current page. */
defineProps<{ items: readonly BreadcrumbItem[] }>();
</script>

<template>
    <nav aria-label="Breadcrumb">
        <ol class="flex flex-wrap items-center gap-1.5 text-sm">
            <li
                v-for="(item, index) in items"
                :key="`${item.label}-${index}`"
                class="inline-flex items-center gap-1.5"
            >
                <ChevronRight
                    v-if="index > 0"
                    class="size-4 shrink-0 text-gray-400 dark:text-gray-600"
                    aria-hidden="true"
                />
                <RouterLink
                    v-if="item.to && index < items.length - 1"
                    :to="item.to"
                    class="inline-flex items-center gap-1.5 text-gray-500 transition-colors hover:text-brand-500 dark:text-gray-400 dark:hover:text-brand-400"
                >
                    <House
                        v-if="index === 0 && item.to === '/'"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                </RouterLink>
                <span
                    v-else
                    class="text-gray-800 dark:text-white/90"
                    :aria-current="
                        index === items.length - 1 ? 'page' : undefined
                    "
                >
                    {{ item.label }}
                </span>
            </li>
        </ol>
    </nav>
</template>
