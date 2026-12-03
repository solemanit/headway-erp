<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/utils/cn';
import FormField from './FormField.vue';
import type { FieldError } from './types';
import { inputClasses } from './variants';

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
        rows?: number;
        maxlength?: number;
        /** Show "used / max" counter when maxlength is set. */
        showCount?: boolean;
        hideLabel?: boolean;
        class?: string;
    }>(),
    { rows: 4, showCount: true },
);

const model = defineModel<string | null | undefined>();

const length = computed(() => (model.value ?? '').length);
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
        <textarea
            :id="controlId"
            :value="model ?? ''"
            :name="name"
            :rows="rows"
            :placeholder="placeholder"
            :required="required"
            :disabled="disabled"
            :readonly="readonly"
            :maxlength="maxlength"
            :aria-invalid="invalid ? 'true' : undefined"
            :aria-describedby="describedBy"
            :aria-required="required ? 'true' : undefined"
            :class="
                cn(inputClasses(invalid), 'h-auto min-h-11 resize-y leading-6')
            "
            @input="model = ($event.target as HTMLTextAreaElement).value"
        />
        <p
            v-if="maxlength && showCount"
            class="mt-1 text-right text-theme-xs text-gray-400 dark:text-gray-500"
            aria-live="polite"
        >
            {{ length }} / {{ maxlength }}
        </p>
    </FormField>
</template>
