<script setup lang="ts">
import { onKeyStroke } from '@vueuse/core';
import { Ellipsis, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { isNavItemActive, type NavSection } from '@/config/navigation';
import { useNavigation } from '@/composables/useNavigation';
import { useUiStore } from '@/stores/ui';
import { cn } from '@/utils/cn';
import BrandLogo from './BrandLogo.vue';
import SidebarNavItem from './SidebarNavItem.vue';

/**
 * TailAdmin sidebar: 290px expanded / 90px collapsed (expands while hovered or
 * focused) on desktop; off-canvas drawer below the xl breakpoint.
 */
const ui = useUiStore();
const route = useRoute();
const { sections } = useNavigation();

const showLabels = computed(() => ui.sidebarShowsLabels);
const path = computed(() => route.path);

function groupKey(section: NavSection, label: string): string {
    return `${section.label}/${label}`;
}

function activeGroup(): string | null {
    for (const section of sections.value) {
        for (const item of section.items) {
            if (item.children?.length && isNavItemActive(item, path.value)) {
                return groupKey(section, item.label);
            }
        }
    }
    return null;
}

const openGroup = ref<string | null>(activeGroup());

watch([path, sections], () => {
    const current = activeGroup();
    if (current) {
        openGroup.value = current;
    }
});

function toggle(key: string): void {
    if (!showLabels.value) {
        ui.setSidebarHovered(true);
        openGroup.value = key;
        return;
    }
    openGroup.value = openGroup.value === key ? null : key;
}

function onNavigate(): void {
    ui.closeMobileSidebar();
}

function onFocusOut(event: FocusEvent): void {
    const next = event.relatedTarget as Node | null;
    if (!next || !(event.currentTarget as HTMLElement).contains(next)) {
        ui.setSidebarHovered(false);
    }
}

onKeyStroke('Escape', () => {
    if (ui.sidebarMobileOpen) {
        ui.closeMobileSidebar();
    }
});
</script>

<template>
    <aside
        id="app-sidebar"
        data-app-sidebar
        aria-label="Main navigation"
        :inert="(!ui.isDesktop && !ui.sidebarMobileOpen) || undefined"
        :class="
            cn(
                'fixed top-0 left-0 z-50 flex h-dvh flex-col border-r border-gray-200 bg-white px-5 transition-[width,transform] duration-300 ease-in-out dark:border-gray-800 dark:bg-gray-900',
                showLabels ? 'w-[290px]' : 'w-[90px]',
                ui.sidebarMobileOpen ? 'translate-x-0' : '-translate-x-full',
                'xl:translate-x-0',
                ui.sidebarHovered && 'shadow-theme-xl',
            )
        "
        @mouseenter="ui.setSidebarHovered(true)"
        @mouseleave="ui.setSidebarHovered(false)"
        @focusin="ui.setSidebarHovered(true)"
        @focusout="onFocusOut"
    >
        <div
            :class="
                cn(
                    'flex h-[76px] shrink-0 items-center gap-2',
                    showLabels ? 'justify-between' : 'justify-center',
                )
            "
        >
            <RouterLink
                to="/"
                class="min-w-0 rounded-lg"
                :aria-label="showLabels ? undefined : 'Go to dashboard'"
                @click="onNavigate"
            >
                <BrandLogo :compact="!showLabels" />
            </RouterLink>
            <button
                v-if="!ui.isDesktop"
                type="button"
                class="flex size-10 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/5"
                aria-label="Close navigation"
                @click="ui.closeMobileSidebar()"
            >
                <X class="size-5" aria-hidden="true" />
            </button>
        </div>

        <nav class="-mx-2 no-scrollbar flex-1 overflow-y-auto px-2 pb-8">
            <div class="flex flex-col gap-6">
                <section
                    v-for="(section, sectionIndex) in sections"
                    :key="section.label"
                    :aria-labelledby="`nav-section-${sectionIndex}`"
                >
                    <h2
                        :id="`nav-section-${sectionIndex}`"
                        :class="
                            cn(
                                'mb-3 flex h-5 items-center text-theme-xs leading-5 font-medium tracking-wider text-gray-400 uppercase',
                                showLabels ? 'justify-start' : 'justify-center',
                            )
                        "
                    >
                        <span :class="!showLabels && 'sr-only'">{{
                            section.label
                        }}</span>
                        <Ellipsis
                            v-if="!showLabels"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </h2>
                    <ul class="flex flex-col gap-1">
                        <SidebarNavItem
                            v-for="item in section.items"
                            :key="item.label"
                            :item="item"
                            :path="path"
                            :show-labels="showLabels"
                            :open="openGroup === groupKey(section, item.label)"
                            @toggle="toggle(groupKey(section, item.label))"
                            @navigate="onNavigate"
                        />
                    </ul>
                </section>
            </div>
        </nav>
    </aside>
</template>
