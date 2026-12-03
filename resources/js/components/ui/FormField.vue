<script setup lang="ts">
import { computed, useId } from 'vue';
import { cn } from '@/utils/cn';
import { firstError, type FieldError } from './types';

/**
 * Label + control + hint/error wrapper shared by every form component.
 * The default slot receives `{ id, describedBy, invalid }` to wire ARIA.
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        id?: string;
        error?: FieldError;
        hint?: string;
        required?: boolean;
        /** Visually hide the label (still announced to screen readers). */
        hideLabel?: boolean;
        class?: string;
        labelClass?: string;
        /** Render the label as a legend-like span (for groups without a single control). */
        labelAs?: 'label' | 'span';
    }>(),
    { labelAs: 'label' },
);

const generatedId = useId();
const controlId = computed(() => props.id ?? `field-${generatedId}`);
const message = computed(() => firstError(props.error));
const hintId = computed(() => `${controlId.value}-hint`);
const errorId = computed(() => `${controlId.value}-error`);
const describedBy = computed(() => {
    const ids: string[] = [];
    if (message.value) {
        ids.push(errorId.value);
    }
    if (props.hint) {
        ids.push(hintId.value);
    }
    return ids.length > 0 ? ids.join(' ') : undefined;
});

defineSlots<{
    default(props: {
        id: string;
        describedBy: string | undefined;
        invalid: boolean;
    }): unknown;
    label?(): unknown;
}>();
</script>

<template>
    <div :class="cn('w-full', props.class)">
        <component
            :is="labelAs"
            v-if="label || $slots.label"
            :for="labelAs === 'label' ? controlId : undefined"
            :class="
                cn(
                    'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400',
                    hideLabel && 'sr-only',
                    labelClass,
                )
            "
        >
            <slot name="label">{{ label }}</slot>
            <span
                v-if="required"
                class="ml-0.5 text-error-500"
                aria-hidden="true"
                >*</span
            >
        </component>

        <slot :id="controlId" :describedBy="describedBy" :invalid="!!message" />

        <p
            v-if="message"
            :id="errorId"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ message }}
        </p>
        <p
            v-if="hint"
            :id="hintId"
            class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400"
        >
            {{ hint }}
        </p>
    </div>
</template>
