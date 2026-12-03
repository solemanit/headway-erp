<script setup lang="ts">
import { useUiStore } from '@/stores/ui';

/** Dims the page behind the mobile off-canvas sidebar; click closes it. */
const ui = useUiStore();
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-200"
        leave-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
    >
        <div
            v-if="ui.sidebarMobileOpen && !ui.isDesktop"
            class="fixed inset-0 z-40 bg-gray-900/50 backdrop-blur-[2px] xl:hidden"
            aria-hidden="true"
            data-app-backdrop
            @click="ui.closeMobileSidebar()"
        />
    </Transition>
</template>
