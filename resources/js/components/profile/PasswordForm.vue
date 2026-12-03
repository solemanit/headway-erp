<script setup lang="ts">
import { KeyRound } from '@lucide/vue';
import { computed } from 'vue';
import { changePassword } from '@/api/auth';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';
import { cn } from '@/utils/cn';

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

/** Simple client-side guidance only; the API enforces the real password rules. */
const strength = computed(() => {
    const value = form.data.password;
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

async function save(): Promise<void> {
    if (form.data.password !== form.data.password_confirmation) {
        form.setErrors({
            password_confirmation: ['The new passwords do not match.'],
        });
        return;
    }
    await form.submit((data) => changePassword(data), {
        resetOnSuccess: true,
        successMessage: (response) =>
            response.message ?? 'Your password has been changed.',
        onError: () => {
            form.data.current_password = '';
        },
    });
}
</script>

<template>
    <AppCard
        title="Change password"
        description="Use a long, unique password. Other devices stay signed in unless you sign them out under Sessions."
        class="max-w-2xl"
    >
        <form class="space-y-5" novalidate @submit.prevent="save">
            <FormInput
                v-model="form.data.current_password"
                label="Current password"
                type="password"
                autocomplete="current-password"
                :error="form.errors.current_password"
                required
            />
            <div>
                <FormInput
                    v-model="form.data.password"
                    label="New password"
                    type="password"
                    autocomplete="new-password"
                    :error="form.errors.password"
                    hint="At least 8 characters. Mix upper and lower case letters, numbers and symbols."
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
                v-model="form.data.password_confirmation"
                label="Confirm new password"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
                required
            />
            <div class="flex justify-end">
                <AppButton
                    type="submit"
                    :icon="KeyRound"
                    :loading="form.processing"
                    >Update password</AppButton
                >
            </div>
        </form>
    </AppCard>
</template>
