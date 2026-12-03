<script setup lang="ts">
import { ArrowLeft, House } from '@lucide/vue';
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import AppButton from '@/components/ui/AppButton.vue';
import { homePath } from '@/router/home';
import { useAuthStore } from '@/stores/auth';

/** Full-height error message used by the 403 and 404 pages (TailAdmin error page). */
defineProps<{
    code: string;
    title: string;
    description: string;
}>();

defineSlots<{ default?(): unknown }>();

const router = useRouter();
const auth = useAuthStore();

const home = computed(() =>
    auth.isAuthenticated
        ? homePath((permission) => auth.can(permission))
        : '/login',
);

function goBack(): void {
    if (window.history.length > 1) {
        router.back();
    } else {
        void router.push(home.value);
    }
}
</script>

<template>
    <div
        class="relative flex min-h-[calc(100dvh-10rem)] flex-col items-center justify-center overflow-hidden px-4 py-16 text-center"
    >
        <p
            class="bg-gradient-to-b from-brand-500 to-brand-300 bg-clip-text text-[96px] leading-none font-bold tracking-tight text-transparent sm:text-[140px] dark:from-brand-400 dark:to-brand-700"
            aria-hidden="true"
        >
            {{ code }}
        </p>
        <h1
            class="mt-6 text-2xl font-semibold text-gray-800 dark:text-white/90"
        >
            {{ title }}
        </h1>
        <p class="mt-3 max-w-md text-base text-gray-500 dark:text-gray-400">
            {{ description }}
        </p>
        <slot />
        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <AppButton variant="outline" :icon="ArrowLeft" @click="goBack"
                >Go back</AppButton
            >
            <AppButton :to="home" :icon="House">{{
                auth.isAuthenticated ? 'Back to home' : 'Sign in'
            }}</AppButton>
        </div>
    </div>
</template>
