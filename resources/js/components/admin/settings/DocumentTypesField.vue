<script setup lang="ts">
import { computed } from 'vue';
import AppButton from '@/components/ui/AppButton.vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import type { SettingValue } from '@/types/settings';
import { DOCUMENT_TYPES, sortDocumentTypes } from './settingsForm';

/** `allowed_document_types`: multi-select restricted to the API's safe list. */
const props = withDefaults(
    defineProps<{
        label: string;
        error?: string;
        readonly?: boolean;
    }>(),
    { error: undefined, readonly: false },
);

const model = defineModel<SettingValue>({ default: null });

const selected = computed<string[]>(() =>
    Array.isArray(model.value)
        ? model.value.filter(
              (value): value is string => typeof value === 'string',
          )
        : [],
);

const allSelected = computed(
    () => selected.value.length === DOCUMENT_TYPES.length,
);

function toggle(value: string, checked: boolean): void {
    const next = checked
        ? [...selected.value, value]
        : selected.value.filter((item) => item !== value);
    model.value = sortDocumentTypes(next);
}

function selectAll(): void {
    model.value = DOCUMENT_TYPES.map((type) => type.value);
}

const errorId = 'allowed-document-types-error';
</script>

<template>
    <fieldset
        class="min-w-0"
        :aria-describedby="props.error ? errorId : undefined"
    >
        <legend
            class="mb-1.5 text-sm font-medium text-gray-700 dark:text-gray-400"
        >
            {{ label }}
        </legend>
        <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
            <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                File types accepted for course documents. Only these safe
                formats can be enabled; at least one is required.
                <span class="font-medium text-gray-700 dark:text-gray-300"
                    >{{ selected.length }} of
                    {{ DOCUMENT_TYPES.length }} allowed.</span
                >
            </p>
            <AppButton
                v-if="!readonly && !allSelected"
                variant="ghost"
                size="sm"
                @click="selectAll"
                >Allow all</AppButton
            >
        </div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <FormCheckbox
                v-for="type in DOCUMENT_TYPES"
                :key="type.value"
                :model-value="selected.includes(type.value)"
                :label="type.label"
                :description="type.description"
                :disabled="readonly"
                :name="`allowed_document_types[${type.value}]`"
                class="rounded-xl border border-gray-200 px-3 py-2.5 dark:border-gray-800"
                @update:model-value="toggle(type.value, $event)"
            />
        </div>
        <p
            v-if="props.error"
            :id="errorId"
            class="mt-2 text-theme-xs text-error-500"
            role="alert"
        >
            {{ props.error }}
        </p>
    </fieldset>
</template>
