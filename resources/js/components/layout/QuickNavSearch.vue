<script setup lang="ts">
import { CornerDownLeft, Search } from '@lucide/vue';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useRouter } from 'vue-router';
import { searchNavigation, type FlatNavItem } from '@/config/navigation';
import { useNavigation } from '@/composables/useNavigation';
import { cn } from '@/utils/cn';

/**
 * Quick navigation: filters the permitted sidebar links as you type;
 * ↑/↓ to move, Enter to open, Escape to close.
 * `inline` = header search with a dropdown; `panel` = list always visible (mobile dialog).
 */
const props = withDefaults(
    defineProps<{
        variant?: 'inline' | 'panel';
        autofocus?: boolean;
        class?: string;
    }>(),
    { variant: 'inline' },
);

const emit = defineEmits<{ navigated: [] }>();

const router = useRouter();
const { links } = useNavigation();

const listId = `quick-nav-${useId()}`;
const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const focused = ref(false);
const activeIndex = ref(0);

const results = computed<FlatNavItem[]>(() =>
    searchNavigation(links.value, query.value).slice(0, 8),
);
const open = computed(
    () =>
        props.variant === 'panel' ||
        (focused.value &&
            (query.value.trim() !== '' || results.value.length > 0)),
);

watch(query, () => {
    activeIndex.value = 0;
});

function optionId(index: number): string {
    return `${listId}-option-${index}`;
}

function move(delta: number): void {
    if (results.value.length === 0) {
        return;
    }
    activeIndex.value =
        (activeIndex.value + delta + results.value.length) %
        results.value.length;
    void nextTick(() => {
        document
            .getElementById(optionId(activeIndex.value))
            ?.scrollIntoView({ block: 'nearest' });
    });
}

function go(item: FlatNavItem | undefined): void {
    if (!item) {
        return;
    }
    query.value = '';
    focused.value = false;
    input.value?.blur();
    void router.push(item.to);
    emit('navigated');
}

function onKeydown(event: KeyboardEvent): void {
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault();
            move(1);
            break;
        case 'ArrowUp':
            event.preventDefault();
            move(-1);
            break;
        case 'Enter':
            event.preventDefault();
            go(results.value[activeIndex.value]);
            break;
        case 'Escape':
            if (query.value !== '') {
                event.stopPropagation();
                query.value = '';
            } else if (props.variant === 'inline') {
                input.value?.blur();
            }
            break;
    }
}

function onBlur(): void {
    // Delay so a click on an option still registers.
    window.setTimeout(() => {
        focused.value = false;
    }, 150);
}

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div :class="cn('relative', props.class)">
        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-gray-500 dark:text-gray-400"
                aria-hidden="true"
            />
            <input
                ref="input"
                v-model="query"
                type="text"
                role="combobox"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="listId"
                aria-autocomplete="list"
                :aria-activedescendant="
                    open && results.length > 0
                        ? optionId(activeIndex)
                        : undefined
                "
                aria-label="Quick navigation: search pages"
                placeholder="Search pages… (e.g. invoices, trial balance)"
                autocomplete="off"
                spellcheck="false"
                :autofocus="autofocus"
                class="h-11 w-full rounded-lg border border-gray-200 bg-transparent py-2.5 pr-16 pl-12 text-sm text-gray-800 shadow-theme-xs outline-hidden placeholder:text-gray-400 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-800 dark:bg-white/[0.03] dark:text-white/90 dark:placeholder:text-white/30 dark:focus:border-brand-800"
                @focus="focused = true"
                @blur="onBlur"
                @keydown="onKeydown"
            />
            <kbd
                v-if="variant === 'inline'"
                class="pointer-events-none absolute top-1/2 right-2.5 hidden -translate-y-1/2 items-center gap-0.5 rounded-lg border border-gray-200 bg-gray-50 px-[7px] py-[4.5px] font-sans text-theme-xs text-gray-500 lg:inline-flex dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-400"
            >
                Ctrl K
            </kbd>
        </div>

        <div
            v-show="open"
            :class="
                cn(
                    variant === 'inline'
                        ? 'absolute inset-x-0 top-full z-50 mt-2 rounded-2xl border border-gray-200 bg-white p-2 shadow-theme-lg dark:border-gray-800 dark:bg-gray-dark'
                        : 'mt-3',
                )
            "
        >
            <ul
                :id="listId"
                role="listbox"
                aria-label="Pages"
                class="custom-scrollbar max-h-80 overflow-y-auto"
            >
                <li
                    v-for="(item, index) in results"
                    :id="optionId(index)"
                    :key="item.to"
                    role="option"
                    :aria-selected="index === activeIndex ? 'true' : 'false'"
                    :class="
                        cn(
                            'flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5',
                            index === activeIndex
                                ? 'bg-gray-100 dark:bg-white/5'
                                : 'hover:bg-gray-50 dark:hover:bg-white/[0.03]',
                        )
                    "
                    @mousedown.prevent
                    @mouseenter="activeIndex = index"
                    @click="go(item)"
                >
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                        aria-hidden="true"
                    >
                        <component
                            :is="item.icon"
                            v-if="item.icon"
                            class="size-4"
                        />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span
                            class="block truncate text-sm font-medium text-gray-800 dark:text-white/90"
                            >{{ item.label }}</span
                        >
                        <span
                            class="block truncate text-theme-xs text-gray-500 dark:text-gray-400"
                            >{{ item.trail }}</span
                        >
                    </span>
                    <CornerDownLeft
                        v-if="index === activeIndex"
                        class="size-4 shrink-0 text-gray-400"
                        aria-hidden="true"
                    />
                </li>
            </ul>
            <p
                v-if="results.length === 0"
                class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400"
                role="status"
            >
                No pages match “{{ query }}”.
            </p>
        </div>
    </div>
</template>
