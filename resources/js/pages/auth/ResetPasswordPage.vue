<script setup lang="ts">
import { ArrowLeft, KeyRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { resetPassword } from '@/api/auth';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';

const route = useRoute();
const router = useRouter();

function queryValue(key: string): string {
    const value = route.query[key];
    return typeof value === 'string' ? value : '';
}

const token = queryValue('token');
const form = useForm({
    email: queryValue('email'),
    password: '',
    password_confirmation: '',
});
const failure = ref<string | null>(null);

const hasToken = computed(() => token !== '');

async function submit(): Promise<void> {
    failure.value = null;
    if (form.data.password !== form.data.password_confirmation) {
        form.setErrors({
            password_confirmation: ['The passwords do not match.'],
        });
        return;
    }
    await form.submit(
        (data) => resetPassword({ token, ...data, email: data.email.trim() }),
        {
            successMessage: false,
            errorMessage: false,
            onSuccess: async () => {
                await router.replace({
                    name: 'login',
                    query: { reason: 'reset' },
                });
            },
            onError: (error) => {
                form.data.password = '';
                form.data.password_confirmation = '';
                if (!error.isValidation) {
                    failure.value = error.message;
                } else if (error.errors?.token) {
                    failure.value =
                        error.errors.token[0] ??
                        'This reset link is invalid or has expired.';
                }
            },
        },
    );
}
</script>

<template>
    <div>
        <RouterLink
            :to="{ name: 'login' }"
            class="mb-6 inline-flex items-center gap-1.5 text-sm text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            Back to sign in
        </RouterLink>

        <div class="mb-8">
            <h1
                class="mb-2 text-3xl font-semibold text-gray-800 dark:text-white/90"
            >
                Choose a new password
            </h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Use at least 8 characters. A mix of letters, numbers and symbols
                makes it stronger.
            </p>
        </div>

        <AppAlert
            v-if="!hasToken"
            variant="error"
            title="Invalid reset link"
            class="mb-6"
        >
            This password reset link is incomplete. Please request a new link.
            <template #actions>
                <AppButton
                    :to="{ name: 'forgot-password' }"
                    size="sm"
                    variant="outline"
                    >Request a new link</AppButton
                >
            </template>
        </AppAlert>

        <template v-else>
            <AppAlert v-if="failure" variant="error" class="mb-6">
                {{ failure }}
                <template #actions>
                    <AppButton
                        :to="{
                            name: 'forgot-password',
                            query: form.data.email
                                ? { email: form.data.email }
                                : {},
                        }"
                        size="sm"
                        variant="outline"
                    >
                        Request a new link
                    </AppButton>
                </template>
            </AppAlert>

            <form class="space-y-5" novalidate @submit.prevent="submit">
                <FormInput
                    v-model="form.data.email"
                    label="Email"
                    type="email"
                    name="email"
                    autocomplete="username"
                    :error="form.errors.email"
                    required
                />
                <FormInput
                    v-model="form.data.password"
                    label="New password"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    :error="form.errors.password"
                    required
                    autofocus
                />
                <FormInput
                    v-model="form.data.password_confirmation"
                    label="Confirm new password"
                    type="password"
                    name="password_confirmation"
                    autocomplete="new-password"
                    :error="form.errors.password_confirmation"
                    required
                />
                <AppButton
                    type="submit"
                    size="lg"
                    block
                    :icon="KeyRound"
                    :loading="form.processing"
                >
                    Reset password
                </AppButton>
            </form>
        </template>
    </div>
</template>
