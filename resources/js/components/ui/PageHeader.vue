<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import Breadcrumbs from '@/components/layout/Breadcrumbs.vue';
import {
    useBreadcrumbs,
    type BreadcrumbItem,
} from '@/composables/useBreadcrumbs';
import { cn } from '@/utils/cn';
import AppButton from './AppButton.vue';

/**
 * Page title block.
 * <PageHeader title="Courses" description="Manage the course catalogue">
 *   <template #actions><AppButton v-can="'courses.create'" :icon="Plus" to="/courses/create">New course</AppButton></template>
 * </PageHeader>
 * Breadcrumbs default to the route trail; pass `:breadcrumbs="[]"` to hide them.
 */
const props = defineProps<{
    title: string;
    description?: string;
    breadcrumbs?: BreadcrumbItem[];
    /** Shows a back button linking here. */
    backTo?: RouteLocationRaw;
    backLabel?: string;
    class?: string;
}>();

defineSlots<{
    actions?(): unknown;
    /** Content beside the title (e.g. a StatusBadge). */
    meta?(): unknown;
    /** Content below the description. */
    default?(): unknown;
}>();

const routeTrail = useBreadcrumbs();
const trail = computed(() => props.breadcrumbs ?? routeTrail.value);
</script>

<template>
    <div :class="cn('mb-6', props.class)">
        <Breadcrumbs v-if="trail.length > 0" :items="trail" class="mb-3" />
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex min-w-0 items-start gap-3">
                <AppButton
                    v-if="backTo"
                    :to="backTo"
                    variant="outline"
                    size="sm"
                    :icon="ArrowLeft"
                    :aria-label="backLabel ?? 'Go back'"
                    class="mt-0.5 shrink-0"
                />
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1
                            class="text-xl font-semibold text-gray-800 sm:text-2xl dark:text-white/90"
                        >
                            {{ title }}
                        </h1>
                        <slot name="meta" />
                    </div>
                    <p
                        v-if="description"
                        class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                    >
                        {{ description }}
                    </p>
                    <slot />
                </div>
            </div>
            <div
                v-if="$slots.actions"
                class="no-print flex flex-wrap items-center gap-2 sm:justify-end"
            >
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>
