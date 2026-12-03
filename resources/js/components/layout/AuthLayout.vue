<script setup lang="ts">
import { BookOpen, ChartLine, ShieldCheck } from '@lucide/vue';
import { useSettingsStore } from '@/stores/settings';
import BrandLogo from './BrandLogo.vue';
import ThemeToggler from './ThemeToggler.vue';

/** TailAdmin split-screen auth layout: form on the left, brand panel on the right (lg+). */
const settings = useSettingsStore();
const year = new Date().getFullYear();

const highlights = [
    {
        icon: BookOpen,
        text: 'Courses, batches, students and enrollments in one place',
    },
    {
        icon: ChartLine,
        text: 'Billing, installments and double-entry accounting',
    },
    {
        icon: ShieldCheck,
        text: 'Role-based access with a complete audit trail',
    },
];
</script>

<template>
    <div class="relative z-1 min-h-dvh bg-white dark:bg-gray-900">
        <div class="flex min-h-dvh flex-col lg:flex-row">
            <main
                class="flex w-full flex-1 flex-col px-5 py-8 sm:px-8 lg:w-1/2"
            >
                <div class="mx-auto w-full max-w-md lg:hidden">
                    <BrandLogo show-tagline />
                </div>
                <div
                    class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10"
                >
                    <slot />
                </div>
                <p
                    class="mx-auto w-full max-w-md text-center text-theme-xs text-gray-500 sm:text-left dark:text-gray-400"
                >
                    &copy; {{ year }} {{ settings.instituteName }}. All rights
                    reserved.
                </p>
            </main>

            <aside
                class="relative hidden w-1/2 items-center justify-center overflow-hidden bg-brand-950 lg:flex dark:bg-white/5"
                aria-label="About this system"
            >
                <div
                    class="absolute inset-0 bg-grid-shape [mask-image:radial-gradient(ellipse_at_center,black_35%,transparent_75%)] opacity-60"
                    aria-hidden="true"
                />
                <div
                    class="absolute -top-32 -right-32 size-96 rounded-full bg-brand-500/25 blur-3xl"
                    aria-hidden="true"
                />
                <div
                    class="absolute -bottom-40 -left-24 size-96 rounded-full bg-blue-light-500/15 blur-3xl"
                    aria-hidden="true"
                />

                <div
                    class="relative z-1 flex max-w-sm flex-col items-center px-8 text-center"
                >
                    <BrandLogo
                        inverted
                        class="mb-6 [&_img]:size-14 [&>span:first-child]:size-14"
                    />
                    <p class="text-base text-white/70">
                        {{
                            settings.tagline ||
                            'Professional IT Training Institute'
                        }}
                    </p>
                    <ul class="mt-10 space-y-4 text-left">
                        <li
                            v-for="item in highlights"
                            :key="item.text"
                            class="flex items-start gap-3 text-sm text-white/70"
                        >
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white"
                                aria-hidden="true"
                            >
                                <component :is="item.icon" class="size-4" />
                            </span>
                            <span class="pt-1.5">{{ item.text }}</span>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>

        <div class="fixed right-5 bottom-5 z-50">
            <ThemeToggler class="shadow-theme-md" />
        </div>
    </div>
</template>
