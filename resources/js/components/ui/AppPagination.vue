<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, useId } from 'vue';
import type { PaginationMeta } from '@/api/types';
import { cn } from '@/utils/cn';
import { formatNumber } from '@/utils/format';

/**
 * <AppPagination :meta="table.meta.value" @page-change="table.setPage" @per-page-change="table.setPerPage" />
 */
const props = withDefaults(
    defineProps<{
        meta: PaginationMeta | null | undefined;
        perPageOptions?: number[];
        showPerPage?: boolean;
        disabled?: boolean;
        /** Number of page buttons on each side of the current page. */
        siblings?: number;
        class?: string;
    }>(),
    {
        perPageOptions: () => [10, 15, 25, 50, 100],
        showPerPage: true,
        siblings: 1,
    },
);

const emit = defineEmits<{
    'page-change': [page: number];
    'per-page-change': [perPage: number];
}>();

const perPageId = `per-page-${useId()}`;

const current = computed(() => props.meta?.current_page ?? 1);
const last = computed(() => Math.max(1, props.meta?.last_page ?? 1));
const total = computed(() => props.meta?.total ?? 0);

const summary = computed(() => {
    if (!props.meta || total.value === 0) {
        return 'No results';
    }
    const from = props.meta.from ?? 0;
    const to = props.meta.to ?? 0;
    return `Showing ${formatNumber(from)}–${formatNumber(to)} of ${formatNumber(total.value)}`;
});

const perPageChoices = computed(() => {
    const value = props.meta?.per_page;
    const options = [...props.perPageOptions];
    if (value && !options.includes(value)) {
        options.push(value);
        options.sort((a, b) => a - b);
    }
    return options;
});

type PageItem = { type: 'page'; page: number } | { type: 'gap'; key: string };

const pages = computed<PageItem[]>(() => {
    const items: PageItem[] = [];
    const start = Math.max(2, current.value - props.siblings);
    const end = Math.min(last.value - 1, current.value + props.siblings);

    items.push({ type: 'page', page: 1 });
    if (start > 2) {
        items.push(
            start === 3
                ? { type: 'page', page: 2 }
                : { type: 'gap', key: 'start' },
        );
    }
    for (let page = start; page <= end; page += 1) {
        items.push({ type: 'page', page });
    }
    if (end < last.value - 1) {
        items.push(
            end === last.value - 2
                ? { type: 'page', page: last.value - 1 }
                : { type: 'gap', key: 'end' },
        );
    }
    if (last.value > 1) {
        items.push({ type: 'page', page: last.value });
    }
    return items;
});

function go(page: number): void {
    if (
        props.disabled ||
        page < 1 ||
        page > last.value ||
        page === current.value
    ) {
        return;
    }
    emit('page-change', page);
}

function onPerPage(event: Event): void {
    const value = Number((event.target as HTMLSelectElement).value);
    if (Number.isFinite(value) && value > 0) {
        emit('per-page-change', value);
    }
}

const pageButton =
    'flex h-9 min-w-9 items-center justify-center rounded-lg px-2 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-50';
</script>

<template>
    <nav
        v-if="meta"
        :class="
            cn(
                'flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between',
                props.class,
            )
        "
        aria-label="Pagination"
    >
        <div
            class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-500 dark:text-gray-400"
        >
            <p aria-live="polite" data-testid="pagination-summary">
                {{ summary }}
            </p>
            <div
                v-if="showPerPage && total > 0"
                class="flex items-center gap-2"
            >
                <label :for="perPageId" class="whitespace-nowrap"
                    >Rows per page</label
                >
                <select
                    :id="perPageId"
                    :value="meta.per_page"
                    :disabled="disabled"
                    class="h-9 rounded-lg border border-gray-300 bg-white px-2.5 pr-7 text-sm text-gray-700 outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
                    data-testid="per-page"
                    @change="onPerPage"
                >
                    <option
                        v-for="option in perPageChoices"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </select>
            </div>
        </div>

        <ul v-if="last > 1" class="flex items-center gap-1">
            <li>
                <button
                    type="button"
                    :class="
                        cn(
                            pageButton,
                            'gap-1 border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-white/5',
                        )
                    "
                    :disabled="disabled || current <= 1"
                    aria-label="Previous page"
                    data-testid="page-prev"
                    @click="go(current - 1)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                    <span class="hidden sm:inline">Previous</span>
                </button>
            </li>
            <li
                v-for="item in pages"
                :key="item.type === 'page' ? `p${item.page}` : item.key"
                :class="
                    item.type === 'page' && item.page === current
                        ? ''
                        : 'hidden sm:block'
                "
            >
                <span
                    v-if="item.type === 'gap'"
                    class="flex h-9 w-6 items-center justify-center text-sm text-gray-400"
                    aria-hidden="true"
                    >…</span
                >
                <button
                    v-else
                    type="button"
                    :class="
                        cn(
                            pageButton,
                            item.page === current
                                ? 'bg-brand-500 text-white hover:bg-brand-600'
                                : 'text-gray-700 hover:bg-brand-50 hover:text-brand-500 dark:text-gray-400 dark:hover:bg-brand-500/15 dark:hover:text-brand-400',
                        )
                    "
                    :aria-current="item.page === current ? 'page' : undefined"
                    :aria-label="`Page ${item.page}`"
                    :disabled="disabled"
                    :data-testid="`page-${item.page}`"
                    @click="go(item.page)"
                >
                    {{ item.page }}
                </button>
            </li>
            <li>
                <button
                    type="button"
                    :class="
                        cn(
                            pageButton,
                            'gap-1 border border-gray-300 bg-white px-2.5 text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-white/5',
                        )
                    "
                    :disabled="disabled || current >= last"
                    aria-label="Next page"
                    data-testid="page-next"
                    @click="go(current + 1)"
                >
                    <span class="hidden sm:inline">Next</span>
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </li>
        </ul>
    </nav>
</template>
