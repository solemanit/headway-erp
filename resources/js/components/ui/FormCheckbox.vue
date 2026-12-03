<script setup lang="ts">
import { Check, Minus } from '@lucide/vue';
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui';
import { computed, useId } from 'vue';
import { cn } from '@/utils/cn';
import { firstError, type FieldError } from './types';

/** <FormCheckbox v-model="form.data.remember" label="Remember me" /> */
const props = defineProps<{
    label?: string;
    description?: string;
    error?: FieldError;
    disabled?: boolean;
    required?: boolean;
    id?: string;
    name?: string;
    /** Shows a dash (e.g. "select all" with a partial selection). */
    indeterminate?: boolean;
    /** Accessible label when no visible label is rendered. */
    ariaLabel?: string;
    class?: string;
}>();

const model = defineModel<boolean>({ default: false });

const generatedId = useId();
const controlId = computed(() => props.id ?? `checkbox-${generatedId}`);
const message = computed(() => firstError(props.error));
const state = computed<boolean | 'indeterminate'>(() =>
    props.indeterminate ? 'indeterminate' : model.value,
);

function update(value: boolean | 'indeterminate' | null): void {
    model.value = value === true;
}
</script>

<template>
    <div :class="cn('flex flex-col', props.class)">
        <div class="flex items-start gap-3">
            <CheckboxRoot
                :id="controlId"
                :model-value="state"
                :disabled="disabled"
                :required="required"
                :name="name"
                :aria-label="label ? undefined : ariaLabel"
                :aria-invalid="message ? 'true' : undefined"
                :aria-describedby="message ? `${controlId}-error` : undefined"
                :class="
                    cn(
                        'peer mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-white text-white shadow-theme-xs transition-colors hover:border-brand-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:border-brand-500 data-[state=checked]:bg-brand-500 data-[state=indeterminate]:border-brand-500 data-[state=indeterminate]:bg-brand-500 dark:border-gray-700 dark:bg-gray-900',
                        message && 'border-error-400 dark:border-error-600',
                    )
                "
                @update:model-value="update"
            >
                <CheckboxIndicator class="flex items-center justify-center">
                    <Minus
                        v-if="indeterminate"
                        class="size-3.5 stroke-3"
                        aria-hidden="true"
                    />
                    <Check
                        v-else
                        class="size-3.5 stroke-3"
                        aria-hidden="true"
                    />
                </CheckboxIndicator>
            </CheckboxRoot>
            <div
                v-if="label || description || $slots.default"
                class="flex flex-col"
            >
                <label
                    :for="controlId"
                    class="cursor-pointer text-sm font-normal text-gray-700 select-none peer-disabled:cursor-not-allowed dark:text-gray-400"
                >
                    <slot>{{ label }}</slot>
                    <span
                        v-if="required"
                        class="ml-0.5 text-error-500"
                        aria-hidden="true"
                        >*</span
                    >
                </label>
                <span
                    v-if="description"
                    class="text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    {{ description }}
                </span>
            </div>
        </div>
        <p
            v-if="message"
            :id="`${controlId}-error`"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ message }}
        </p>
    </div>
</template>
