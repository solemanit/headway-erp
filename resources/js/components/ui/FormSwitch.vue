<script setup lang="ts">
import { SwitchRoot, SwitchThumb } from 'reka-ui';
import { computed, useId } from 'vue';
import { cn } from '@/utils/cn';
import { firstError, type FieldError } from './types';

/** <FormSwitch v-model="form.data.is_active" label="Active" description="Visible in enrollment forms" /> */
const props = defineProps<{
    label?: string;
    description?: string;
    error?: FieldError;
    disabled?: boolean;
    id?: string;
    name?: string;
    ariaLabel?: string;
    class?: string;
}>();

const model = defineModel<boolean>({ default: false });

const generatedId = useId();
const controlId = computed(() => props.id ?? `switch-${generatedId}`);
const message = computed(() => firstError(props.error));
</script>

<template>
    <div :class="cn('flex flex-col', props.class)">
        <div class="flex items-start gap-3">
            <SwitchRoot
                :id="controlId"
                v-model="model"
                :disabled="disabled"
                :name="name"
                :aria-label="label ? undefined : ariaLabel"
                :aria-invalid="message ? 'true' : undefined"
                :aria-describedby="
                    description ? `${controlId}-description` : undefined
                "
                class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full bg-gray-200 p-0.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:bg-brand-500 dark:bg-white/10 dark:data-[state=checked]:bg-brand-500"
            >
                <SwitchThumb
                    class="pointer-events-none block size-5 rounded-full bg-white shadow-theme-sm transition-transform duration-200 data-[state=checked]:translate-x-5"
                />
            </SwitchRoot>
            <div v-if="label || description" class="flex flex-col">
                <label
                    v-if="label"
                    :for="controlId"
                    class="cursor-pointer text-sm font-medium text-gray-700 select-none dark:text-gray-400"
                >
                    {{ label }}
                </label>
                <span
                    v-if="description"
                    :id="`${controlId}-description`"
                    class="text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    {{ description }}
                </span>
            </div>
        </div>
        <p
            v-if="message"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ message }}
        </p>
    </div>
</template>
