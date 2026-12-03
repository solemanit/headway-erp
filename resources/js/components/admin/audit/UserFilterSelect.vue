<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { fetchUserOptions } from '@/api/admin';
import FormSelect from '@/components/ui/FormSelect.vue';
import type { UserOption } from '@/types/admin';

/** Remote user picker on GET /users/options?search= (active users, max 50). */
const props = withDefaults(
    defineProps<{
        label?: string;
        placeholder?: string;
        /** Name to show for a pre-selected user (e.g. restored from the URL). */
        initialLabel?: string;
        class?: string;
    }>(),
    { label: 'User', placeholder: 'All users' },
);

const model = defineModel<string | number | null>({ default: null });

const options = ref<UserOption[]>([]);
const loading = ref(false);
let requestId = 0;

async function search(term: string): Promise<void> {
    requestId += 1;
    const current = requestId;
    loading.value = true;
    try {
        const response = await fetchUserOptions(term);
        if (current === requestId) {
            options.value = response.data;
        }
    } catch {
        if (current === requestId) {
            options.value = [];
        }
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}

onMounted(() => {
    void search('');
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
        :label="props.label"
        :placeholder="placeholder"
        :loading="loading"
        :initial-label="
            model ? (props.initialLabel ?? `User #${model}`) : undefined
        "
        :class="props.class"
        empty-text="No matching users"
        searchable
        remote
        clearable
        hide-label
        @search="search"
        @update:model-value="onUpdate"
    />
</template>
