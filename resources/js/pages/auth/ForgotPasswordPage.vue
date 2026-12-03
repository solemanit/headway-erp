<script setup lang="ts">
import { ArrowLeft, Mail, Send } from '@lucide/vue';
import { ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { forgotPassword } from '@/api/auth';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';

const route = useRoute();
const initialEmail =
    typeof route.query.email === 'string' ? route.query.email : '';

const form = useForm({ email: initialEmail });
const sentMessage = ref<string | null>(null);
const failure = ref<string | null>(null);

async function submit(): Promise<void> {
    sentMessage.value = null;
    failure.value = null;
    await form.submit((data) => forgotPassword(data.email.trim()), {
        successMessage: false,
        errorMessage: false,
        onSuccess: (response) => {
            sentMessage.value =
                response.message ??
                'If an account exists for that email address, we have sent a password reset link.';
        },
        onError: (error) => {
            if (!error.isValidation) {
                failure.value =
                    error.status === 429
                        ? 'Too many requests. Please wait a minute before trying again.'
                        : error.message;
            }
        },
    });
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
                Forgot your password?
            </h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Enter the email address linked to your account and we'll send
                you a link to reset your password.
            </p>
        </div>

        <AppAlert
            v-if="sentMessage"
            variant="success"
            title="Check your inbox"
            class="mb-6"
        >
            {{ sentMessage }} The link expires after a while, so use it soon.
        </AppAlert>
        <AppAlert v-if="failure" variant="error" class="mb-6">{{
            failure
        }}</AppAlert>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <FormInput
                v-model="form.data.email"
                label="Email"
                type="email"
                name="email"
                autocomplete="email"
                inputmode="email"
                placeholder="you@example.com"
                :icon="Mail"
                :error="form.errors.email"
                required
                autofocus
            />
            <AppButton
                type="submit"
                size="lg"
                block
                :icon="Send"
                :loading="form.processing"
            >
                {{ sentMessage ? 'Send the link again' : 'Email reset link' }}
            </AppButton>
        </form>
    </div>
</template>
