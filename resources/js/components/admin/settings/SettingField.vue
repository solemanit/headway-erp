<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormSwitch from '@/components/ui/FormSwitch.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import type { SettingItem, SettingValue } from '@/types/settings';
import {
    fieldConfig,
    numberPreview,
    resolveControl,
    stableStringify,
    switchDescription,
} from './settingsForm';

/**
 * One scalar setting rendered by its type (string, integer, decimal, boolean,
 * json, file). Composite settings (logo, payment accounts, document types)
 * have dedicated components.
 */
const props = withDefaults(
    defineProps<{
        item: SettingItem;
        error?: string;
        readonly?: boolean;
    }>(),
    { error: undefined, readonly: false },
);

const model = defineModel<SettingValue>({ default: null });

const control = computed(() => resolveControl(props.item));
const config = computed(() => fieldConfig(props.item.key));
const fieldId = computed(() => `setting-${props.item.key}`);

const textValue = computed<string>(() => {
    const value = model.value;
    if (value === null || value === undefined) {
        return '';
    }
    return typeof value === 'object' ? stableStringify(value) : String(value);
});

function onText(value: string | number | null | undefined): void {
    model.value = value === null || value === undefined ? '' : String(value);
}

function onNumber(value: string | number | null | undefined): void {
    model.value = value === undefined || value === '' ? null : value;
}

const numberValue = computed(() => {
    const value = model.value;
    return typeof value === 'number' || typeof value === 'string'
        ? value
        : null;
});

const selectValue = computed(() => {
    const value = model.value;
    return typeof value === 'number' || typeof value === 'string'
        ? value
        : null;
});

function onSelect(value: unknown): void {
    model.value =
        typeof value === 'number' || typeof value === 'string' ? value : null;
}

const switchValue = computed<boolean>({
    get: () => model.value === true,
    set: (value) => {
        model.value = value;
    },
});

/* ---------------- Timezone ---------------- */

const timezoneOptions = computed(() => {
    if (control.value !== 'timezone') {
        return [];
    }
    let zones: string[] = [];
    try {
        zones =
            typeof Intl.supportedValuesOf === 'function'
                ? Intl.supportedValuesOf('timeZone')
                : [];
    } catch {
        zones = [];
    }
    const current = typeof model.value === 'string' ? model.value : '';
    if (current !== '' && !zones.includes(current)) {
        zones = [current, ...zones];
    }
    return zones.map((zone) => ({
        value: zone,
        label: zone.replace(/_/g, ' '),
    }));
});

/* ---------------- Hints ---------------- */

const hint = computed(() => {
    const preview = numberPreview(props.item.key, textValue.value);
    const base = config.value.hint;
    if (preview) {
        const sample = `Next number looks like ${preview}.`;
        return base ? `${base} ${sample}` : sample;
    }
    return base;
});

/* ---------------- Generic JSON ---------------- */

const jsonText = ref('');
const jsonError = ref<string | null>(null);

function formatJson(value: SettingValue): string {
    return value === null || value === undefined
        ? ''
        : JSON.stringify(value, null, 2);
}

watch(
    () =>
        control.value === 'json' ? stableStringify(model.value ?? null) : '',
    () => {
        if (control.value !== 'json') {
            return;
        }
        // Do not reformat while the text being typed still parses to the same value.
        try {
            const parsed: unknown = jsonText.value.trim()
                ? JSON.parse(jsonText.value)
                : null;
            if (
                stableStringify(parsed) === stableStringify(model.value ?? null)
            ) {
                return;
            }
        } catch {
            // Unparseable text gets replaced by the new value below.
        }
        jsonText.value = formatJson(model.value);
        jsonError.value = null;
    },
    { immediate: true },
);

function onJson(value: string | null | undefined): void {
    jsonText.value = value ?? '';
    const text = jsonText.value.trim();
    if (text === '') {
        jsonError.value = null;
        model.value = null;
        return;
    }
    try {
        model.value = JSON.parse(text) as SettingValue;
        jsonError.value = null;
    } catch {
        jsonError.value = 'Enter valid JSON.';
    }
}

const fileUrl = computed(() =>
    typeof model.value === 'string' && model.value !== '' ? model.value : null,
);
</script>

<template>
    <FormSwitch
        v-if="control === 'switch'"
        :id="fieldId"
        v-model="switchValue"
        :label="item.label"
        :description="switchDescription(item.key) ?? config.hint"
        :error="error"
        :disabled="readonly"
        :name="item.key"
    />

    <FormTextarea
        v-else-if="control === 'textarea'"
        :id="fieldId"
        :model-value="textValue"
        :label="item.label"
        :hint="hint"
        :placeholder="config.placeholder"
        :maxlength="config.maxlength"
        :required="config.required"
        :error="error"
        :readonly="readonly"
        :name="item.key"
        :rows="3"
        @update:model-value="onText"
    />

    <FormSelect
        v-else-if="control === 'select'"
        :id="fieldId"
        :model-value="selectValue"
        :options="item.options ?? []"
        :label="item.label"
        :hint="hint"
        :required="config.required"
        :error="error"
        :disabled="readonly"
        :name="item.key"
        @update:model-value="onSelect"
    />

    <FormSelect
        v-else-if="control === 'timezone' && timezoneOptions.length > 0"
        :id="fieldId"
        :model-value="selectValue"
        :options="timezoneOptions"
        :label="item.label"
        :hint="hint ?? 'Used for dates, reports and scheduled reminders.'"
        :required="config.required"
        :error="error"
        :disabled="readonly"
        :name="item.key"
        searchable
        @update:model-value="onSelect"
    />

    <FormInput
        v-else-if="control === 'number'"
        :id="fieldId"
        :model-value="numberValue"
        type="number"
        :label="item.label"
        :hint="hint"
        :min="config.min"
        :max="config.max"
        step="1"
        inputmode="numeric"
        :required="config.required"
        :error="error"
        :readonly="readonly"
        :name="item.key"
        @update:model-value="onNumber"
    >
        <template v-if="config.suffix" #suffix>{{ config.suffix }}</template>
    </FormInput>

    <FormInput
        v-else-if="control === 'decimal'"
        :id="fieldId"
        :model-value="textValue"
        :label="item.label"
        :hint="hint"
        inputmode="decimal"
        :placeholder="config.placeholder ?? '0.00'"
        :required="config.required"
        :error="error"
        :readonly="readonly"
        :name="item.key"
        @update:model-value="onText"
    >
        <template v-if="config.suffix" #suffix>{{ config.suffix }}</template>
    </FormInput>

    <FormTextarea
        v-else-if="control === 'json'"
        :id="fieldId"
        :model-value="jsonText"
        :label="item.label"
        :hint="config.hint ?? 'JSON value.'"
        :error="jsonError ?? error"
        :readonly="readonly"
        :name="item.key"
        :rows="6"
        :show-count="false"
        class="font-mono"
        @update:model-value="onJson"
    />

    <FormField
        v-else-if="control === 'file' || control === 'logo'"
        :id="fieldId"
        :label="item.label"
        :error="error"
        label-as="span"
    >
        <a
            v-if="fileUrl"
            :href="fileUrl"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400"
        >
            View file
            <ExternalLink class="size-3.5" aria-hidden="true" />
        </a>
        <span v-else class="text-sm text-gray-500 dark:text-gray-400"
            >No file uploaded.</span
        >
    </FormField>

    <FormInput
        v-else
        :id="fieldId"
        :model-value="textValue"
        :type="
            control === 'email' || control === 'url' || control === 'tel'
                ? control
                : 'text'
        "
        :label="item.label"
        :hint="hint"
        :placeholder="config.placeholder"
        :maxlength="config.maxlength"
        :required="config.required"
        :error="error"
        :readonly="readonly"
        :name="item.key"
        :autocomplete="
            control === 'email'
                ? 'email'
                : control === 'tel'
                  ? 'tel'
                  : control === 'url'
                    ? 'url'
                    : 'off'
        "
        @update:model-value="onText"
    />
</template>
