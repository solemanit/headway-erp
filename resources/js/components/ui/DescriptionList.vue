<script setup lang="ts">
import { cn } from '@/utils/cn';
import type { DescriptionItem } from './types';

/**
 * Label/value grid for detail pages.
 * <DescriptionList :items="[{ label: 'Code', value: course.code }, { key: 'status', label: 'Status' }]" :columns="3">
 *   <template #item-status><StatusBadge :status="course.status" /></template>
 * </DescriptionList>
 */
withDefaults(
    defineProps<{
        items: readonly DescriptionItem[];
        columns?: 1 | 2 | 3 | 4;
        class?: string;
    }>(),
    { columns: 2 },
);

defineSlots<Record<`item-${string}`, () => unknown>>();

const COLUMNS = {
    1: 'grid-cols-1',
    2: 'grid-cols-1 sm:grid-cols-2',
    3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
    4: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
} as const;

const SPANS = {
    1: '',
    2: 'sm:col-span-2',
    full: 'col-span-full',
} as const;

function show(value: string | number | null | undefined): string {
    return value === null || value === undefined || value === ''
        ? '—'
        : String(value);
}
</script>

<template>
    <dl :class="cn('grid gap-x-6 gap-y-5', COLUMNS[columns], $props.class)">
        <div
            v-for="(item, index) in items"
            :key="item.key ?? `${item.label}-${index}`"
            :class="SPANS[item.span ?? 1]"
        >
            <dt
                class="text-theme-xs font-medium text-gray-500 dark:text-gray-400"
            >
                {{ item.label }}
            </dt>
            <dd
                class="mt-1 text-sm font-medium break-words text-gray-800 dark:text-white/90"
            >
                <slot v-if="item.key" :name="`item-${item.key}`">{{
                    show(item.value)
                }}</slot>
                <template v-else>{{ show(item.value) }}</template>
            </dd>
        </div>
    </dl>
</template>
