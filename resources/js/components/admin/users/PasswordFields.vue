<script setup lang="ts">
import { computed } from 'vue';
import FormInput from '@/components/ui/FormInput.vue';
import type { FieldError } from '@/components/ui/types';
import { cn } from '@/utils/cn';

/**
 * New password + confirmation with a client-side strength hint
 * (guidance only — the API enforces Password::defaults()).
 */
withDefaults(
    defineProps<{
        passwordLabel?: string;
        confirmationLabel?: string;
        passwordError?: FieldError;
        confirmationError?: FieldError;
        disabled?: boolean;
    }>(),
    {
        passwordLabel: 'Password',
        confirmationLabel: 'Confirm password',
    },
);

const password = defineModel<string>('password', { default: '' });
const confirmation = defineModel<string>('confirmation', { default: '' });

const strength = computed(() => {
    const value = password.value;
    if (value === '') {
        return null;
    }
    let score = 0;
    if (value.length >= 8) score += 1;
    if (value.length >= 12) score += 1;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score += 1;
    if (/\d/.test(value)) score += 1;
    if (/[^A-Za-z0-9]/.test(value)) score += 1;
    if (value.length < 8) {
        return { level: 1, label: 'Too short', tone: 'bg-error-500' };
    }
    if (score <= 2) {
        return { level: 2, label: 'Weak', tone: 'bg-warning-500' };
    }
    if (score <= 3) {
        return { level: 3, label: 'Good', tone: 'bg-blue-light-500' };
    }
    return { level: 4, label: 'Strong', tone: 'bg-success-500' };
});

const mismatch = computed(
    () =>
        confirmation.value !== '' &&
        password.value !== '' &&
        confirmation.value !== password.value,
);
</script>

<template>
    <div class="space-y-5">
        <div>
            <FormInput
                v-model="password"
                :label="passwordLabel"
                type="password"
                autocomplete="new-password"
                :error="passwordError"
                :disabled="disabled"
                :maxlength="255"
                hint="Use at least 8 characters with upper and lower case letters, numbers and symbols."
                required
            />
            <div
                v-if="strength"
                class="mt-2 flex items-center gap-3"
                aria-live="polite"
            >
                <div class="flex flex-1 gap-1" aria-hidden="true">
                    <span
                        v-for="segment in 4"
                        :key="segment"
                        :class="
                            cn(
                                'h-1.5 flex-1 rounded-full',
                                segment <= strength.level
                                    ? strength.tone
                                    : 'bg-gray-200 dark:bg-gray-800',
                            )
                        "
                    />
                </div>
                <span
                    class="w-20 text-right text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    <span class="sr-only">Password strength: </span
                    >{{ strength.label }}
                </span>
            </div>
        </div>
        <FormInput
            v-model="confirmation"
            :label="confirmationLabel"
            type="password"
            autocomplete="new-password"
            :error="
                confirmationError ??
                (mismatch ? 'The passwords do not match.' : undefined)
            "
            :disabled="disabled"
            :maxlength="255"
            required
        />
    </div>
</template>
