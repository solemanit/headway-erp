<script setup lang="ts">
import { onKeyStroke } from '@vueuse/core';
import { Menu, PanelLeftClose, PanelLeftOpen, Search, X } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import { RouterLink } from 'vue-router';
import AppModal from '@/components/ui/AppModal.vue';
import { useUiStore } from '@/stores/ui';
import BrandLogo from './BrandLogo.vue';
import NotificationDropdown from './NotificationDropdown.vue';
import QuickNavSearch from './QuickNavSearch.vue';
import ThemeToggler from './ThemeToggler.vue';
import UserDropdown from './UserDropdown.vue';

/** Sticky top bar: sidebar toggle, quick navigation, theme, notifications, account. */
const ui = useUiStore();
const desktopSearch = ref<InstanceType<typeof QuickNavSearch> | null>(null);
const mobileSearchOpen = ref(false);

onKeyStroke(['k', 'K'], (event) => {
    if (!(event.ctrlKey || event.metaKey)) {
        return;
    }
    event.preventDefault();
    if (
        desktopSearch.value &&
        window.matchMedia('(min-width: 1024px)').matches
    ) {
        desktopSearch.value.focus();
    } else {
        mobileSearchOpen.value = true;
    }
});

async function onMobileSearchOpen(): Promise<void> {
    mobileSearchOpen.value = true;
    await nextTick();
}
</script>

<template>
    <header
        data-app-header
        class="sticky top-0 z-40 flex w-full border-b border-gray-200 bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/80 dark:border-gray-800 dark:bg-gray-900/95 dark:supports-[backdrop-filter]:bg-gray-900/80"
    >
        <div
            class="flex w-full items-center justify-between gap-3 px-3 py-3 sm:gap-4 xl:px-6 xl:py-4"
        >
            <div class="flex min-w-0 items-center gap-2 sm:gap-4">
                <button
                    type="button"
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-gray-200 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 lg:size-11 dark:border-gray-800 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                    :aria-label="
                        ui.isDesktop
                            ? ui.sidebarExpanded
                                ? 'Collapse sidebar'
                                : 'Expand sidebar'
                            : ui.sidebarMobileOpen
                              ? 'Close navigation'
                              : 'Open navigation'
                    "
                    :aria-expanded="
                        (
                            ui.isDesktop
                                ? ui.sidebarExpanded
                                : ui.sidebarMobileOpen
                        )
                            ? 'true'
                            : 'false'
                    "
                    aria-controls="app-sidebar"
                    @click="ui.toggleSidebar()"
                >
                    <template v-if="ui.isDesktop">
                        <PanelLeftClose
                            v-if="ui.sidebarExpanded"
                            class="size-5"
                            aria-hidden="true"
                        />
                        <PanelLeftOpen
                            v-else
                            class="size-5"
                            aria-hidden="true"
                        />
                    </template>
                    <template v-else>
                        <X
                            v-if="ui.sidebarMobileOpen"
                            class="size-5"
                            aria-hidden="true"
                        />
                        <Menu v-else class="size-5" aria-hidden="true" />
                    </template>
                </button>

                <RouterLink
                    to="/"
                    class="min-w-0 rounded-lg xl:hidden"
                    aria-label="Go to dashboard"
                >
                    <BrandLogo class="hidden sm:inline-flex" />
                    <BrandLogo compact class="sm:hidden" />
                </RouterLink>

                <QuickNavSearch
                    ref="desktopSearch"
                    class="hidden w-[430px] lg:block"
                />
            </div>

            <div class="flex shrink-0 items-center gap-2 2xsm:gap-3">
                <button
                    type="button"
                    class="flex size-11 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 hover:bg-gray-100 hover:text-gray-700 lg:hidden dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800"
                    aria-label="Search pages"
                    @click="onMobileSearchOpen"
                >
                    <Search class="size-5" aria-hidden="true" />
                </button>
                <ThemeToggler />
                <NotificationDropdown />
                <UserDropdown />
            </div>
        </div>

        <AppModal
            v-model:open="mobileSearchOpen"
            title="Quick navigation"
            size="md"
        >
            <QuickNavSearch
                variant="panel"
                autofocus
                @navigated="mobileSearchOpen = false"
            />
        </AppModal>
    </header>
</template>
