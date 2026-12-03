<script setup lang="ts" generic="T extends Record<string, any>">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    CircleX,
    Inbox,
    RotateCcw,
} from '@lucide/vue';
import { computed, useSlots, type Component } from 'vue';
import { cn } from '@/utils/cn';
import AppButton from './AppButton.vue';
import EmptyState from './EmptyState.vue';
import FormCheckbox from './FormCheckbox.vue';
import SkeletonBlock from './SkeletonBlock.vue';
import type { Breakpoint, TableColumn } from './types';

type RowKey = string | number;

/**
 * Server-driven data table.
 *
 * <DataTable :columns="columns" :rows="table.rows.value" :loading="table.loading.value"
 *            :sort="table.params.sort" @update:sort="table.setSort">
 *   <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
 *   <template #actions="{ row }">…</template>
 *   <template #footer><AppPagination :meta="table.meta.value" … /></template>
 * </DataTable>
 */
const props = withDefaults(
    defineProps<{
        columns: readonly TableColumn[];
        rows: readonly T[];
        loading?: boolean;
        /** Property name or function giving a stable row key (default "id"). */
        rowKey?: string | ((row: T, index: number) => RowKey);
        selectable?: boolean;
        /** Number of placeholder rows shown on first load. */
        skeletonRows?: number;
        emptyTitle?: string;
        emptyDescription?: string;
        emptyIcon?: Component;
        /** Error message; shows an error state with a Retry button (emits `retry`). */
        error?: string | null;
        stickyHeader?: boolean;
        /** CSS max-height for a vertically scrolling body, e.g. "32rem". */
        maxHeight?: string;
        clickableRows?: boolean;
        dense?: boolean;
        /** Card border & background (disable when nesting inside AppCard). */
        bordered?: boolean;
        /** Accessible table caption (visually hidden). */
        caption?: string;
        actionsLabel?: string;
    }>(),
    {
        loading: false,
        rowKey: 'id',
        skeletonRows: 5,
        emptyTitle: 'No records found',
        emptyDescription: 'Try adjusting your search or filters.',
        error: null,
        stickyHeader: true,
        bordered: true,
        actionsLabel: 'Actions',
    },
);

const sort = defineModel<string | null | undefined>('sort');
const selected = defineModel<RowKey[]>('selected', { default: () => [] });

const emit = defineEmits<{
    sort: [sort: string | null];
    'row-click': [row: T, index: number];
    retry: [];
}>();

defineSlots<{
    [key: `cell-${string}`]: (props: {
        row: T;
        value: unknown;
        index: number;
    }) => unknown;
    [key: `header-${string}`]: (props: { column: TableColumn }) => unknown;
    actions?: (props: { row: T; index: number }) => unknown;
    empty?: () => unknown;
    'bulk-actions'?: (props: {
        selected: RowKey[];
        clear: () => void;
    }) => unknown;
    footer?: () => unknown;
}>();

const slots = useSlots();

const HIDE_BELOW: Record<Breakpoint, string> = {
    sm: 'hidden sm:table-cell',
    md: 'hidden md:table-cell',
    lg: 'hidden lg:table-cell',
    xl: 'hidden xl:table-cell',
};

const ALIGN = {
    left: 'text-left',
    center: 'text-center',
    right: 'text-right',
} as const;

const hasActions = computed(() => !!slots.actions);
const columnCount = computed(
    () =>
        props.columns.length +
        (props.selectable ? 1 : 0) +
        (hasActions.value ? 1 : 0),
);
const showSkeleton = computed(() => props.loading && props.rows.length === 0);
const showError = computed(() => !props.loading && !!props.error);
const showEmpty = computed(
    () => !props.loading && !props.error && props.rows.length === 0,
);
const cellPadding = computed(() => (props.dense ? 'px-4 py-2.5' : 'px-5 py-4'));

function keyOf(row: T, index: number): RowKey {
    if (typeof props.rowKey === 'function') {
        return props.rowKey(row, index);
    }
    const value = row[props.rowKey] as unknown;
    return typeof value === 'string' || typeof value === 'number'
        ? value
        : index;
}

function valueOf(row: T, key: string): unknown {
    return key.split('.').reduce<unknown>((current, part) => {
        if (current !== null && typeof current === 'object') {
            return (current as Record<string, unknown>)[part];
        }
        return undefined;
    }, row);
}

function display(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    return String(value);
}

function columnClasses(column: TableColumn): string {
    return cn(
        ALIGN[column.align ?? 'left'],
        column.hideBelow && HIDE_BELOW[column.hideBelow],
    );
}

/* ---------------- Sorting ---------------- */

function sortField(column: TableColumn): string {
    return column.sortKey ?? column.key;
}

function sortDirection(column: TableColumn): 'asc' | 'desc' | null {
    const primary = (sort.value ?? '').split(',')[0]?.trim();
    const field = sortField(column);
    if (primary === field) {
        return 'asc';
    }
    if (primary === `-${field}`) {
        return 'desc';
    }
    return null;
}

function ariaSort(
    column: TableColumn,
): 'ascending' | 'descending' | 'none' | undefined {
    if (!column.sortable) {
        return undefined;
    }
    const direction = sortDirection(column);
    return direction === 'asc'
        ? 'ascending'
        : direction === 'desc'
          ? 'descending'
          : 'none';
}

function toggleSort(column: TableColumn): void {
    const field = sortField(column);
    const direction = sortDirection(column);
    const next =
        direction === null ? field : direction === 'asc' ? `-${field}` : null;
    sort.value = next;
    emit('sort', next);
}

/* ---------------- Selection ---------------- */

const pageKeys = computed(() =>
    props.rows.map((row, index) => keyOf(row, index)),
);
const selectedOnPage = computed(() =>
    pageKeys.value.filter((key) => selected.value.includes(key)),
);
const allSelected = computed(
    () =>
        pageKeys.value.length > 0 &&
        selectedOnPage.value.length === pageKeys.value.length,
);
const someSelected = computed(
    () => selectedOnPage.value.length > 0 && !allSelected.value,
);

function toggleAll(checked: boolean): void {
    const others = selected.value.filter(
        (key) => !pageKeys.value.includes(key),
    );
    selected.value = checked ? [...others, ...pageKeys.value] : others;
}

function toggleRow(key: RowKey, checked: boolean): void {
    const without = selected.value.filter((item) => item !== key);
    selected.value = checked ? [...without, key] : without;
}

function clearSelection(): void {
    selected.value = [];
}

/* ---------------- Row click ---------------- */

function isInteractive(target: EventTarget | null): boolean {
    return (
        target instanceof Element &&
        !!target.closest(
            'a,button,input,select,textarea,label,[role="menuitem"],[role="checkbox"]',
        )
    );
}

function onRowClick(event: MouseEvent, row: T, index: number): void {
    if (props.clickableRows && !isInteractive(event.target)) {
        emit('row-click', row, index);
    }
}

function onRowKeydown(event: KeyboardEvent, row: T, index: number): void {
    if (
        props.clickableRows &&
        event.key === 'Enter' &&
        event.target === event.currentTarget
    ) {
        emit('row-click', row, index);
    }
}
</script>

<template>
    <div
        :class="
            cn(
                'relative w-full',
                bordered &&
                    'overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]',
            )
        "
    >
        <div
            v-if="selectable && selected.length > 0 && $slots['bulk-actions']"
            class="flex flex-wrap items-center gap-3 border-b border-gray-100 bg-brand-25 px-5 py-3 dark:border-gray-800 dark:bg-brand-500/10"
        >
            <span class="text-sm font-medium text-gray-700 dark:text-gray-300"
                >{{ selected.length }} selected</span
            >
            <slot
                name="bulk-actions"
                :selected="selected"
                :clear="clearSelection"
            />
        </div>

        <div
            v-if="loading && rows.length > 0"
            class="absolute inset-x-0 top-0 z-20 h-0.5 overflow-hidden bg-brand-100 dark:bg-brand-500/20"
            role="progressbar"
            aria-label="Loading"
        >
            <div
                class="h-full w-1/3 animate-progress-indeterminate bg-brand-500"
            />
        </div>

        <div
            class="custom-scrollbar w-full overflow-x-auto"
            :class="maxHeight && 'overflow-y-auto'"
            :style="maxHeight ? { maxHeight } : undefined"
        >
            <table
                class="w-full min-w-full border-collapse"
                :aria-busy="loading ? 'true' : 'false'"
            >
                <caption v-if="caption" class="sr-only">
                    {{ caption }}
                </caption>
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th
                            v-if="selectable"
                            scope="col"
                            :class="
                                cn(
                                    'w-12 px-5 py-3',
                                    stickyHeader &&
                                        'sticky top-0 z-10 bg-white dark:bg-gray-900',
                                )
                            "
                        >
                            <FormCheckbox
                                :model-value="allSelected"
                                :indeterminate="someSelected"
                                :disabled="rows.length === 0"
                                aria-label="Select all rows on this page"
                                @update:model-value="toggleAll"
                            />
                        </th>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            :aria-sort="ariaSort(column)"
                            :style="
                                column.width
                                    ? { width: column.width }
                                    : undefined
                            "
                            :class="
                                cn(
                                    dense ? 'px-4 py-2.5' : 'px-5 py-3',
                                    'text-theme-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400',
                                    columnClasses(column),
                                    stickyHeader &&
                                        'sticky top-0 z-10 bg-white dark:bg-gray-900',
                                    column.headerClass,
                                )
                            "
                        >
                            <slot
                                :name="`header-${column.key}`"
                                :column="column"
                            >
                                <button
                                    v-if="column.sortable"
                                    type="button"
                                    :class="
                                        cn(
                                            '-mx-1 inline-flex items-center gap-1 rounded px-1 hover:text-gray-700 dark:hover:text-gray-200',
                                            column.align === 'right' &&
                                                'flex-row-reverse',
                                            sortDirection(column) &&
                                                'text-gray-800 dark:text-white/90',
                                        )
                                    "
                                    :aria-label="`Sort by ${column.label}`"
                                    :data-testid="`sort-${column.key}`"
                                    @click="toggleSort(column)"
                                >
                                    {{ column.label }}
                                    <ArrowUp
                                        v-if="sortDirection(column) === 'asc'"
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortDirection(column) === 'desc'
                                        "
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3.5 opacity-50"
                                        aria-hidden="true"
                                    />
                                </button>
                                <template v-else>{{ column.label }}</template>
                            </slot>
                        </th>
                        <th
                            v-if="hasActions"
                            scope="col"
                            :class="
                                cn(
                                    dense ? 'px-4 py-2.5' : 'px-5 py-3',
                                    'text-right text-theme-xs font-medium text-gray-500 dark:text-gray-400',
                                    stickyHeader &&
                                        'sticky top-0 z-10 bg-white dark:bg-gray-900',
                                )
                            "
                        >
                            <span class="sr-only">{{ actionsLabel }}</span>
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <template v-if="showSkeleton">
                        <tr
                            v-for="placeholder in skeletonRows"
                            :key="`skeleton-${placeholder}`"
                            data-testid="skeleton-row"
                        >
                            <td v-if="selectable" :class="cellPadding">
                                <SkeletonBlock class="size-5" />
                            </td>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                :class="cn(cellPadding, columnClasses(column))"
                            >
                                <SkeletonBlock
                                    class="h-4"
                                    :class="
                                        placeholder % 2 === 0
                                            ? 'w-3/4'
                                            : 'w-1/2'
                                    "
                                />
                            </td>
                            <td v-if="hasActions" :class="cellPadding">
                                <SkeletonBlock class="ml-auto h-8 w-8" />
                            </td>
                        </tr>
                    </template>

                    <tr v-else-if="showError">
                        <td :colspan="columnCount">
                            <EmptyState
                                :icon="CircleX"
                                title="Unable to load data"
                                :description="error ?? undefined"
                                compact
                            >
                                <AppButton
                                    variant="outline"
                                    size="sm"
                                    :icon="RotateCcw"
                                    @click="emit('retry')"
                                    >Retry</AppButton
                                >
                            </EmptyState>
                        </td>
                    </tr>

                    <tr v-else-if="showEmpty">
                        <td :colspan="columnCount">
                            <slot name="empty">
                                <EmptyState
                                    :icon="emptyIcon ?? Inbox"
                                    :title="emptyTitle"
                                    :description="emptyDescription"
                                    compact
                                />
                            </slot>
                        </td>
                    </tr>

                    <template v-else>
                        <tr
                            v-for="(row, index) in rows"
                            :key="keyOf(row, index)"
                            :class="
                                cn(
                                    'transition-colors hover:bg-gray-50 dark:hover:bg-white/[0.02]',
                                    clickableRows &&
                                        'cursor-pointer focus-visible:bg-gray-50 dark:focus-visible:bg-white/[0.04]',
                                    selected.includes(keyOf(row, index)) &&
                                        'bg-brand-25 dark:bg-brand-500/5',
                                    loading && 'opacity-60',
                                )
                            "
                            :tabindex="clickableRows ? 0 : undefined"
                            data-focus-ring="inset"
                            data-testid="data-row"
                            @click="onRowClick($event, row, index)"
                            @keydown="onRowKeydown($event, row, index)"
                        >
                            <td v-if="selectable" :class="cellPadding">
                                <FormCheckbox
                                    :model-value="
                                        selected.includes(keyOf(row, index))
                                    "
                                    :aria-label="`Select row ${index + 1}`"
                                    @update:model-value="
                                        (checked: boolean) =>
                                            toggleRow(
                                                keyOf(row, index),
                                                checked,
                                            )
                                    "
                                />
                            </td>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                :class="
                                    cn(
                                        cellPadding,
                                        'text-theme-sm text-gray-600 dark:text-gray-400',
                                        columnClasses(column),
                                        column.class,
                                    )
                                "
                            >
                                <slot
                                    :name="`cell-${column.key}`"
                                    :row="row"
                                    :value="valueOf(row, column.key)"
                                    :index="index"
                                >
                                    {{ display(valueOf(row, column.key)) }}
                                </slot>
                            </td>
                            <td
                                v-if="hasActions"
                                :class="
                                    cn(
                                        cellPadding,
                                        'text-right whitespace-nowrap',
                                    )
                                "
                            >
                                <slot
                                    name="actions"
                                    :row="row"
                                    :index="index"
                                />
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div
            v-if="$slots.footer"
            class="border-t border-gray-100 dark:border-gray-800"
        >
            <slot name="footer" />
        </div>
    </div>
</template>
