<script setup lang="ts">
import { TooltipProvider } from 'reka-ui';
import { computed, watch } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import { Toaster } from 'vue-sonner';
import AdminLayout from '@/components/layout/AdminLayout.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';
import RouteProgress from '@/components/layout/RouteProgress.vue';
import ConfirmationModal from '@/components/ui/ConfirmationModal.vue';
import { applyDocumentTitle } from '@/router/guards';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import { useUiStore } from '@/stores/ui';
import type { AppLayout } from '@/env';

const route = useRoute();
const auth = useAuthStore();
const ui = useUiStore();
const settings = useSettingsStore();

/** Layout from route meta; the admin shell is only used for signed-in users (e.g. 404 for guests). */
const layout = computed<AppLayout>(() => {
    const requested = route.meta.layout ?? 'admin';
    return requested === 'admin' && !auth.isAuthenticated ? 'blank' : requested;
});

// Re-title once the institute name arrives from /settings/public.
watch(
    () => settings.instituteName,
    (name) => applyDocumentTitle(route.meta.title, name),
);
</script>

<template>
    <TooltipProvider :delay-duration="300">
        <RouteProgress />

        <AdminLayout v-if="layout === 'admin'">
            <RouterView />
        </AdminLayout>
        <AuthLayout v-else-if="layout === 'auth'">
            <RouterView />
        </AuthLayout>
        <RouterView v-else />

        <ConfirmationModal />
        <Toaster
            position="top-right"
            :theme="ui.theme"
            rich-colors
            close-button
            :duration="5000"
            :visible-toasts="4"
            :toast-options="{ class: 'font-sans' }"
        />
    </TooltipProvider>
</template>
