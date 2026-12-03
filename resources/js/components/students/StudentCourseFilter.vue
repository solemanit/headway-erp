<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { fetchCourseFilterOptions } from '@/api/students';
import FormSelect from '@/components/ui/FormSelect.vue';
import type { StudentCourseOption } from '@/types/students';

/** Remote course picker for the student list (GET /courses/options?search=). */
const props = withDefaults(
    defineProps<{
        placeholder?: string;
        /** Label for a pre-selected course (e.g. restored from the URL). */
        initialLabel?: string;
        class?: string;
    }>(),
    { placeholder: 'All courses' },
);

const model = defineModel<string | number | null>({ default: null });

const options = ref<StudentCourseOption[]>([]);
const loading = ref(false);
let controller: AbortController | null = null;

async function search(term: string): Promise<void> {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true;
    try {
        const response = await fetchCourseFilterOptions(term, {
            signal: current.signal,
        });
        if (!current.signal.aborted) {
            options.value = response.data;
        }
    } catch {
        if (!current.signal.aborted) {
            options.value = [];
        }
    } finally {
        if (controller === current) {
            controller = null;
            loading.value = false;
        }
    }
}

onMounted(() => {
    void search('');
});

onBeforeUnmount(() => {
    controller?.abort();
});

function onUpdate(value: unknown): void {
    model.value =
        typeof value === 'number' || typeof value === 'string' ? value : null;
}
</script>

<template>
    <FormSelect
        :model-value="model"
        :options="options"
        label="Course"
        :placeholder="placeholder"
        :loading="loading"
        :initial-label="
            model ? (props.initialLabel ?? `Course #${model}`) : undefined
        "
        :class="props.class"
        empty-text="No matching courses"
        searchable
        remote
        clearable
        hide-label
        @search="search"
        @update:model-value="onUpdate"
    />
</template>
