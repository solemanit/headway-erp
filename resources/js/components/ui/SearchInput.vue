<script setup lang="ts">
import { Search, X } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { cn } from '@/utils/cn';

/**
 * Debounced search box. `v-model` updates `debounce` ms after typing stops;
 * Enter applies immediately; Escape clears.
 * <SearchInput v-model="table.params.search" placeholder="Search courses…" />
 */
const props = withDefaults(
    defineProps<{
        placeholder?: string;
        debounce?: number;
        /** Accessible label (the input has no visible label). */
        label?: string;
        disabled?: boolean;
        id?: string;
        class?: string;
    }>(),
    {
        placeholder: 'Search…',
        debounce: 300,
        label: 'Search',
    },
);

const model = defineModel<string | null | undefined>({ default: '' });
const emit = defineEmits<{ search: [term: string] }>();

const draft = ref(model.value ?? '');
let timer: ReturnType<typeof setTimeout> | undefined;

watch(model, (value) => {
    if ((value ?? '') !== draft.value) {
        draft.value = value ?? '';
    }
});

function commit(value: string): void {
    clearTimeout(timer);
    if (value !== (model.value ?? '')) {
        model.value = value;
    }
    emit('search', value);
}

function onInput(event: Event): void {
    draft.value = (event.target as HTMLInputElement).value;
    clearTimeout(timer);
    timer = setTimeout(() => commit(draft.value), props.debounce);
}

function clear(): void {
    draft.value = '';
    commit('');
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div :class="cn('relative w-full sm:w-72', props.class)" role="search">
        <Search
            class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-gray-500 dark:text-gray-400"
            aria-hidden="true"
        />
        <input
            :id="id"
            type="search"
            :value="draft"
            :placeholder="placeholder"
            :aria-label="label"
            :disabled="disabled"
            autocomplete="off"
            class="h-11 w-full rounded-lg border border-gray-300 bg-transparent py-2.5 pr-10 pl-11 text-sm text-gray-800 shadow-theme-xs outline-hidden placeholder:text-gray-400 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30 dark:focus:border-brand-800"
            @input="onInput"
            @keydown.enter.prevent="commit(draft)"
            @keydown.esc="draft !== '' && clear()"
        />
        <button
            v-if="draft !== ''"
            type="button"
            class="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
            aria-label="Clear search"
            @click="clear"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
