<script setup lang="ts">
import { LogIn, Mail } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { isApiError } from '@/api/types';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';
import { safeRedirect } from '@/router/guards';
import { homePath } from '@/router/home';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';

const auth = useAuthStore();
const settings = useSettingsStore();
const route = useRoute();
const router = useRouter();

const form = useForm({ email: '', password: '', remember: false });

type Notice = {
    variant: 'info' | 'success' | 'warning' | 'error';
    title?: string;
    message: string;
};

const notice = ref<Notice | null>(initialNotice());
const lockedSeconds = ref(0);
let lockTimer: ReturnType<typeof setInterval> | undefined;

function initialNotice(): Notice | null {
    switch (route.query.reason) {
        case 'expired':
            return {
                variant: 'info',
                message: 'Your session has expired. Please sign in again.',
            };
        case 'inactive':
            return {
                variant: 'error',
                title: 'Account deactivated',
                message:
                    'Your account has been deactivated. Please contact the administrator.',
            };
        case 'reset':
            return {
                variant: 'success',
                message:
                    'Your password has been reset. You can now sign in with your new password.',
            };
        default:
            return null;
    }
}

function startLock(seconds: number): void {
    clearInterval(lockTimer);
    lockedSeconds.value = seconds;
    lockTimer = setInterval(() => {
        lockedSeconds.value = Math.max(0, lockedSeconds.value - 1);
        if (lockedSeconds.value === 0) {
            clearInterval(lockTimer);
            if (notice.value?.title === 'Too many attempts') {
                notice.value = null;
            }
        }
    }, 1000);
}

onBeforeUnmount(() => clearInterval(lockTimer));

const locked = computed(() => lockedSeconds.value > 0);

async function submit(): Promise<void> {
    if (locked.value) {
        return;
    }
    notice.value = null;
    await form.submit(
        (data) =>
            auth.login({
                email: data.email.trim(),
                password: data.password,
                remember: data.remember,
            }),
        {
            successMessage: false,
            errorMessage: false,
            onSuccess: async () => {
                const target =
                    safeRedirect(route.query.redirect) ??
                    homePath((permission) => auth.can(permission));
                await router.replace(target);
            },
            onError: (error) => {
                form.data.password = '';
                if (error.status === 403 && error.code === 'account_inactive') {
                    notice.value = {
                        variant: 'error',
                        title: 'Account deactivated',
                        message: error.message,
                    };
                } else if (error.status === 429) {
                    const seconds = error.retryAfter ?? 60;
                    startLock(seconds);
                    notice.value = {
                        variant: 'warning',
                        title: 'Too many attempts',
                        message: `Too many sign-in attempts. Please wait ${seconds} seconds and try again.`,
                    };
                } else if (error.status === 422 && !error.isValidation) {
                    notice.value = { variant: 'error', message: error.message };
                } else if (
                    error.status === 0 ||
                    error.status >= 500 ||
                    error.status === 419
                ) {
                    notice.value = {
                        variant: 'error',
                        title: 'Unable to sign in',
                        message: error.message,
                    };
                }
            },
        },
    );
}

function onUnexpected(error: unknown): void {
    if (!isApiError(error)) {
        notice.value = {
            variant: 'error',
            message: 'Something went wrong. Please try again.',
        };
    }
}
</script>

<template>
    <div>
        <div class="mb-8">
            <h1
                class="mb-2 text-3xl font-semibold text-gray-800 dark:text-white/90"
            >
                Sign in
            </h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Welcome back to {{ settings.instituteName }}. Enter your email
                and password to continue.
            </p>
        </div>

        <AppAlert
            v-if="notice"
            :variant="notice.variant"
            :title="notice.title"
            class="mb-6"
        >
            {{ notice.message }}
            <template v-if="locked"> ({{ lockedSeconds }}s)</template>
        </AppAlert>

        <form
            class="space-y-5"
            novalidate
            @submit.prevent="submit().catch(onUnexpected)"
        >
            <FormInput
                v-model="form.data.email"
                label="Email"
                type="email"
                name="email"
                autocomplete="username"
                inputmode="email"
                placeholder="you@example.com"
                :icon="Mail"
                :error="form.errors.email"
                required
                autofocus
            />
            <FormInput
                v-model="form.data.password"
                label="Password"
                type="password"
                name="password"
                autocomplete="current-password"
                placeholder="Enter your password"
                :error="form.errors.password"
                required
            />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <FormCheckbox
                    v-model="form.data.remember"
                    label="Keep me signed in"
                />
                <RouterLink
                    :to="{
                        name: 'forgot-password',
                        query: form.data.email
                            ? { email: form.data.email }
                            : {},
                    }"
                    class="text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400"
                >
                    Forgot password?
                </RouterLink>
            </div>
            <AppButton
                type="submit"
                size="lg"
                block
                :icon="LogIn"
                :loading="form.processing"
                :disabled="locked"
            >
                {{
                    form.processing
                        ? 'Signing in…'
                        : locked
                          ? `Try again in ${lockedSeconds}s`
                          : 'Sign in'
                }}
            </AppButton>
        </form>
    </div>
</template>
