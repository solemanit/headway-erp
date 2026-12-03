<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useMoney } from '@/composables/useMoney';
import { cn } from '@/utils/cn';
import { formatMoney, normalizeMoneyInput } from '@/utils/format';
import FormField from './FormField.vue';
import type { FieldError } from './types';
import { inputClasses } from './variants';

/**
 * Money input. The model is a decimal string with 2 places ("1250.00") or null —
 * the same representation the API uses; no floating point is involved.
 * Shows "1,250.00" when not focused and the raw value while editing.
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        placeholder?: string;
        error?: FieldError;
        hint?: string;
        required?: boolean;
        disabled?: boolean;
        readonly?: boolean;
        id?: string;
        name?: string;
        allowNegative?: boolean;
        hideLabel?: boolean;
        size?: 'sm' | 'md';
        class?: string;
    }>(),
    { placeholder: '0.00', size: 'md' },
);

const model = defineModel<string | null | undefined>();
const emit = defineEmits<{ blur: [event: FocusEvent] }>();

const { symbol } = useMoney();
const focused = ref(false);
const draft = ref('');

function syncDraft(): void {
    draft.value =
        model.value === null || model.value === undefined
            ? ''
            : String(model.value);
}

watch(
    model,
    () => {
        if (!focused.value) {
            syncDraft();
        }
    },
    { immediate: true },
);

const display = computed(() => {
    if (focused.value) {
        return draft.value;
    }
    if (
        model.value === null ||
        model.value === undefined ||
        model.value === ''
    ) {
        return '';
    }
    return formatMoney(model.value, {
        symbol: false,
        fallback: String(model.value),
    });
});

function sanitize(raw: string): string {
    let value = raw
        .replace(/,/g, '')
        .replace(props.allowNegative ? /[^\d.-]/g : /[^\d.]/g, '');
    if (props.allowNegative) {
        const negative = value.startsWith('-');
        value = (negative ? '-' : '') + value.replace(/-/g, '');
    }
    const [integer = '', ...rest] = value.split('.');
    if (rest.length > 0) {
        value = `${integer}.${rest.join('').slice(0, 2)}`;
    }
    return value;
}

function onInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    const clean = sanitize(target.value);
    if (clean !== target.value) {
        target.value = clean;
    }
    draft.value = clean;
    model.value = clean === '' || clean === '-' || clean === '.' ? null : clean;
}

function onFocus(): void {
    focused.value = true;
    syncDraft();
}

function onBlur(event: FocusEvent): void {
    focused.value = false;
    const normalized =
        draft.value === '' ? null : normalizeMoneyInput(draft.value);
    model.value = normalized;
    syncDraft();
    emit('blur', event);
}
</script>

<template>
    <FormField
        :id="id"
        v-slot="{ id: controlId, describedBy, invalid }"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :hide-label="hideLabel"
        :class="props.class"
    >
        <div class="relative">
            <span
                class="pointer-events-none absolute top-1/2 left-0 flex h-full -translate-y-1/2 items-center border-r border-gray-200 px-3.5 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400"
                aria-hidden="true"
            >
                {{ symbol }}
            </span>
            <input
                :id="controlId"
                :value="display"
                type="text"
                inputmode="decimal"
                autocomplete="off"
                :name="name"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :readonly="readonly"
                :aria-invalid="invalid ? 'true' : undefined"
                :aria-describedby="describedBy"
                :aria-required="required ? 'true' : undefined"
                :class="
                    inputClasses(
                        invalid,
                        cn(
                            'pl-13 text-right tabular-nums',
                            size === 'sm' && 'h-9 pr-3',
                        ),
                    )
                "
                @focus="onFocus"
                @blur="onBlur"
                @input="onInput"
            />
        </div>
    </FormField>
</template>
