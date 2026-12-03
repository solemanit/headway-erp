<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import { computed, ref, type Component } from 'vue';
import { cn } from '@/utils/cn';
import FormField from './FormField.vue';
import type { FieldError } from './types';
import { inputClasses } from './variants';

/**
 * <FormInput v-model="form.data.email" label="Email" type="email" :error="form.errors.email" required />
 * `type="number"` emits numbers (or null when empty); password inputs get a show/hide toggle.
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        type?:
            | 'text'
            | 'email'
            | 'password'
            | 'number'
            | 'tel'
            | 'url'
            | 'search'
            | 'time';
        placeholder?: string;
        error?: FieldError;
        hint?: string;
        required?: boolean;
        disabled?: boolean;
        readonly?: boolean;
        id?: string;
        name?: string;
        autocomplete?: string;
        inputmode?:
            | 'none'
            | 'text'
            | 'decimal'
            | 'numeric'
            | 'tel'
            | 'search'
            | 'email'
            | 'url';
        maxlength?: number;
        min?: number | string;
        max?: number | string;
        step?: number | string;
        /** Leading icon (lucide component). */
        icon?: Component;
        /** Show the password visibility toggle (password inputs only). */
        revealable?: boolean;
        hideLabel?: boolean;
        size?: 'sm' | 'md';
        class?: string;
        inputClass?: string;
        autofocus?: boolean;
    }>(),
    {
        type: 'text',
        revealable: true,
        size: 'md',
    },
);

const model = defineModel<string | number | null | undefined>();

const emit = defineEmits<{
    blur: [event: FocusEvent];
    focus: [event: FocusEvent];
    enter: [event: KeyboardEvent];
}>();

defineSlots<{
    prefix?(): unknown;
    suffix?(): unknown;
}>();

const input = ref<HTMLInputElement | null>(null);
const revealed = ref(false);

const isPassword = computed(() => props.type === 'password');
const inputType = computed(() =>
    isPassword.value && revealed.value ? 'text' : props.type,
);
const displayValue = computed(() =>
    model.value === null || model.value === undefined
        ? ''
        : String(model.value),
);

function onInput(event: Event): void {
    const raw = (event.target as HTMLInputElement).value;
    if (props.type === 'number') {
        if (raw === '') {
            model.value = null;
            return;
        }
        const parsed = Number(raw);
        model.value = Number.isNaN(parsed) ? null : parsed;
        return;
    }
    model.value = raw;
}

defineExpose({
    focus: () => input.value?.focus(),
    select: () => input.value?.select(),
    el: input,
});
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
                v-if="icon"
                class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-gray-500 dark:text-gray-400"
                aria-hidden="true"
            >
                <component :is="icon" class="size-5" />
            </span>
            <span
                v-if="$slots.prefix"
                class="absolute top-1/2 left-3.5 -translate-y-1/2 text-sm text-gray-500 dark:text-gray-400"
            >
                <slot name="prefix" />
            </span>
            <input
                :id="controlId"
                ref="input"
                :value="displayValue"
                :type="inputType"
                :name="name"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :readonly="readonly"
                :autocomplete="autocomplete"
                :inputmode="inputmode"
                :maxlength="maxlength"
                :min="min"
                :max="max"
                :step="step"
                :autofocus="autofocus"
                :aria-invalid="invalid ? 'true' : undefined"
                :aria-describedby="describedBy"
                :aria-required="required ? 'true' : undefined"
                :class="
                    inputClasses(
                        invalid,
                        cn(
                            size === 'sm' && 'h-9 px-3',
                            (icon || $slots.prefix) && 'pl-11',
                            (isPassword && revealable) || $slots.suffix
                                ? 'pr-11'
                                : '',
                            inputClass,
                        ),
                    )
                "
                @input="onInput"
                @blur="emit('blur', $event)"
                @focus="emit('focus', $event)"
                @keydown.enter="emit('enter', $event)"
            />
            <button
                v-if="isPassword && revealable"
                type="button"
                class="absolute top-1/2 right-2 flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                :aria-label="revealed ? 'Hide password' : 'Show password'"
                :aria-pressed="revealed ? 'true' : 'false'"
                :disabled="disabled"
                @click="revealed = !revealed"
            >
                <EyeOff v-if="revealed" class="size-5" aria-hidden="true" />
                <Eye v-else class="size-5" aria-hidden="true" />
            </button>
            <span
                v-else-if="$slots.suffix"
                class="absolute top-1/2 right-3.5 -translate-y-1/2 text-sm text-gray-500 dark:text-gray-400"
            >
                <slot name="suffix" />
            </span>
        </div>
    </FormField>
</template>
