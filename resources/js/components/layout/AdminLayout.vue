<script setup lang="ts">
import { useUiStore } from '@/stores/ui';
import { cn } from '@/utils/cn';
import AppHeader from './AppHeader.vue';
import AppSidebar from './AppSidebar.vue';
import Backdrop from './Backdrop.vue';

/** Authenticated application shell (TailAdmin admin layout). */
const ui = useUiStore();
</script>

<template>
    <div class="min-h-screen xl:flex">
        <a
            href="#main-content"
            class="sr-only z-[100001] rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            Skip to main content
        </a>
        <AppSidebar />
        <Backdrop />
        <div
            data-app-content
            :class="
                cn(
                    'flex min-w-0 flex-1 flex-col transition-[margin] duration-300 ease-in-out',
                    ui.sidebarExpanded ? 'xl:ml-[290px]' : 'xl:ml-[90px]',
                )
            "
        >
            <AppHeader />
            <main
                id="main-content"
                tabindex="-1"
                class="mx-auto w-full max-w-(--breakpoint-2xl) flex-1 p-4 outline-hidden md:p-6"
            >
                <slot />
            </main>
        </div>
    </div>
</template>
