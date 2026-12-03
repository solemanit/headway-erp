<script setup lang="ts">
import { computed, ref } from 'vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import { suggestionOptions, type SuggestionOption } from './auditOptions';

/**
 * Searchable select with curated suggestions that also accepts any typed
 * value ("Use “…”"), for exact-match filters whose values are open-ended.
 */
const props = withDefaults(
    defineProps<{
        options: readonly SuggestionOption[];
        label: string;
        placeholder?: string;
        class?: string;
    }>(),
    { placeholder: 'Any' },
);

const model = defineModel<string | null>({ default: null });

const term = ref('');

const items = computed(() =>
    suggestionOptions(props.options, term.value, model.value),
);

function onUpdate(value: unknown): void {
    model.value =
        typeof value === 'string' && value.trim() !== '' ? value.trim() : null;
}
</script>

<template>
    <FormSelect
        :model-value="model"
        :options="items"
        :label="label"
        :placeholder="placeholder"
        :class="props.class"
        :search-debounce="120"
        empty-text="Type to search"
        searchable
        remote
        clearable
        hide-label
        @search="term = $event"
        @update:model-value="onUpdate"
    />
</template>
