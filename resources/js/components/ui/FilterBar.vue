<script setup lang="ts">
import { RotateCcw } from '@lucide/vue';
import { cn } from '@/utils/cn';
import AppButton from './AppButton.vue';

/**
 * Responsive toolbar above a DataTable (§12.5): filters stack on mobile.
 * <FilterBar :show-reset="table.hasActiveFilters.value" @reset="table.resetFilters">
 *   <SearchInput v-model="table.params.search" />
 *   <FilterDropdown … />
 *   <template #actions><ExportMenu … /></template>
 * </FilterBar>
 */
defineProps<{
    showReset?: boolean;
    class?: string;
}>();

const emit = defineEmits<{ reset: [] }>();

defineSlots<{ default?(): unknown; actions?(): unknown }>();
</script>

<template>
    <div
        :class="
            cn(
                'no-print mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between',
                $props.class,
            )
        "
        role="toolbar"
        aria-label="Filters"
    >
        <div
            class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center"
        >
            <slot />
            <AppButton
                v-if="showReset"
                variant="ghost"
                :icon="RotateCcw"
                @click="emit('reset')"
                >Reset</AppButton
            >
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
