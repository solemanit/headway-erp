<script setup lang="ts">
import { onMounted, ref } from 'vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import type { FieldError, SelectOptionInput } from '@/components/ui/types';
import { academicErrorMessage } from './errors';

type Value = string | number;

/**
 * Searchable select backed by an `/…/options?search=` endpoint: the first
 * options load on mount and typing queries the API (debounced by FormSelect).
 * Pass `initialLabel` on edit forms so the saved value shows before its
 * option is loaded (e.g. an inactive category or a former employee).
 */
const props = withDefaults(
    defineProps<{
        fetcher: (search: string) => Promise<SelectOptionInput[]>;
        label?: string;
        placeholder?: string;
        error?: FieldError;
        hint?: string;
        required?: boolean;
        disabled?: boolean;
        clearable?: boolean;
        initialLabel?: string;
        emptyText?: string;
        hideLabel?: boolean;
        size?: 'sm' | 'md';
        id?: string;
        class?: string;
    }>(),
    {
        placeholder: 'Search…',
        clearable: true,
        emptyText: 'No matches found',
        size: 'md',
    },
);

const model = defineModel<Value | null | undefined>();
const emit = defineEmits<{ select: [option: SelectOptionInput | null] }>();

const options = ref<SelectOptionInput[]>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);
let requestId = 0;

async function load(search = ''): Promise<void> {
    requestId += 1;
    const current = requestId;
    loading.value = true;
    loadError.value = null;
    try {
        const result = await props.fetcher(search);
        if (current === requestId) {
            options.value = result;
        }
    } catch (error: unknown) {
        if (current === requestId) {
            options.value = [];
            loadError.value = academicErrorMessage(
                error,
                'The options could not be loaded.',
            );
        }
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}

function onUpdate(value: Value | Value[] | null | undefined): void {
    model.value = Array.isArray(value) ? (value[0] ?? null) : (value ?? null);
}

onMounted(() => {
    void load();
});

defineExpose({ reload: load });
</script>

<template>
    <FormSelect
        :model-value="model"
        :options="options"
        searchable
        remote
        :clearable="clearable"
        :loading="loading"
        :label="label"
        :placeholder="placeholder"
        :error="error"
        :hint="hint"
        :required="required"
        :disabled="disabled"
        :initial-label="initialLabel"
        :empty-text="loadError ?? emptyText"
        :hide-label="hideLabel"
        :size="size"
        :id="id"
        :class="props.class"
        @update:model-value="onUpdate"
        @search="load"
        @select="emit('select', $event)"
    />
</template>
