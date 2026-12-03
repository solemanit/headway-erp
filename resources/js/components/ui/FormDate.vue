<script setup lang="ts">
import { Calendar, Clock } from '@lucide/vue';
import { computed, ref } from 'vue';
import { cn } from '@/utils/cn';
import FormField from './FormField.vue';
import type { FieldError } from './types';
import { inputClasses } from './variants';

/**
 * Native date picker styled like TailAdmin. Model is "YYYY-MM-DD" (API date
 * format), "YYYY-MM" for type="month", "HH:MM" for type="time", or null.
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        type?: 'date' | 'month' | 'time' | 'datetime-local';
        error?: FieldError;
        hint?: string;
        required?: boolean;
        disabled?: boolean;
        readonly?: boolean;
        id?: string;
        name?: string;
        min?: string;
        max?: string;
        hideLabel?: boolean;
        size?: 'sm' | 'md';
        class?: string;
    }>(),
    { type: 'date', size: 'md' },
);

const model = defineModel<string | null | undefined>();

const input = ref<HTMLInputElement | null>(null);
const icon = computed(() => (props.type === 'time' ? Clock : Calendar));

function openPicker(): void {
    const element = input.value;
    if (!element || props.disabled || props.readonly) {
        return;
    }
    element.focus();
    try {
        element.showPicker?.();
    } catch {
        // showPicker is unavailable or not allowed (e.g. cross-origin frame); focus suffices.
    }
}

function onInput(event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    model.value = value === '' ? null : value;
}

defineExpose({ focus: () => input.value?.focus() });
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
            <input
                :id="controlId"
                ref="input"
                :type="type"
                :value="model ?? ''"
                :name="name"
                :min="min"
                :max="max"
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
                            'pr-11 [color-scheme:light] dark:[color-scheme:dark]',
                            size === 'sm' && 'h-9 px-3',
                        ),
                    )
                "
                @input="onInput"
                @click="openPicker"
            />
            <button
                type="button"
                class="absolute top-1/2 right-2 flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-gray-500 hover:text-gray-700 disabled:cursor-not-allowed dark:text-gray-400 dark:hover:text-gray-200"
                :aria-label="
                    type === 'time' ? 'Open time picker' : 'Open calendar'
                "
                :disabled="disabled || readonly"
                tabindex="-1"
                @click="openPicker"
            >
                <component :is="icon" class="size-5" aria-hidden="true" />
            </button>
        </div>
    </FormField>
</template>
