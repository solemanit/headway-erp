import { useMediaQuery } from '@vueuse/core';
import { defineStore } from 'pinia';
import { computed, ref, watch } from 'vue';
import { readStorage, writeStorage } from '@/utils/storage';

export type Theme = 'light' | 'dark';

const THEME_KEY = 'theme';
const SIDEBAR_KEY = 'sidebar-expanded';

/** Desktop layout (persistent sidebar) starts at Tailwind's `xl` breakpoint. */
export const DESKTOP_MEDIA_QUERY = '(min-width: 1280px)';

function systemPrefersDark(): boolean {
    return typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-color-scheme: dark)').matches
        : false;
}

function applyThemeClass(theme: Theme): void {
    if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle('dark', theme === 'dark');
    }
}

export const useUiStore = defineStore('ui', () => {
    /* ---------------- Theme ---------------- */

    const savedTheme = readStorage(THEME_KEY);
    /** Explicit user choice; null = follow the operating system. */
    const themePreference = ref<Theme | null>(
        savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : null,
    );
    const systemDark = ref(systemPrefersDark());
    const theme = computed<Theme>(
        () => themePreference.value ?? (systemDark.value ? 'dark' : 'light'),
    );
    const isDark = computed(() => theme.value === 'dark');

    if (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function'
    ) {
        const query = window.matchMedia('(prefers-color-scheme: dark)');
        query.addEventListener?.('change', (event) => {
            systemDark.value = event.matches;
        });
    }

    watch(theme, applyThemeClass, { immediate: true });

    function setTheme(next: Theme): void {
        themePreference.value = next;
        writeStorage(THEME_KEY, next);
    }

    function toggleTheme(): void {
        setTheme(isDark.value ? 'light' : 'dark');
    }

    /* ---------------- Sidebar ---------------- */

    const isDesktop = useMediaQuery(DESKTOP_MEDIA_QUERY);
    const sidebarExpanded = ref(readStorage(SIDEBAR_KEY) !== 'false');
    const sidebarMobileOpen = ref(false);
    const sidebarHovered = ref(false);

    /** Whether the sidebar currently shows labels (expanded, hover-expanded or mobile). */
    const sidebarShowsLabels = computed(
        () => !isDesktop.value || sidebarExpanded.value || sidebarHovered.value,
    );

    watch(sidebarExpanded, (value) =>
        writeStorage(SIDEBAR_KEY, value ? 'true' : 'false'),
    );

    watch(isDesktop, (desktop) => {
        if (desktop) {
            sidebarMobileOpen.value = false;
        }
        sidebarHovered.value = false;
    });

    function toggleSidebar(): void {
        if (isDesktop.value) {
            sidebarExpanded.value = !sidebarExpanded.value;
            sidebarHovered.value = false;
        } else {
            sidebarMobileOpen.value = !sidebarMobileOpen.value;
        }
    }

    function closeMobileSidebar(): void {
        sidebarMobileOpen.value = false;
    }

    function setSidebarHovered(value: boolean): void {
        sidebarHovered.value =
            value && isDesktop.value && !sidebarExpanded.value;
    }

    return {
        theme,
        themePreference,
        isDark,
        setTheme,
        toggleTheme,
        isDesktop,
        sidebarExpanded,
        sidebarMobileOpen,
        sidebarHovered,
        sidebarShowsLabels,
        toggleSidebar,
        closeMobileSidebar,
        setSidebarHovered,
    };
});
