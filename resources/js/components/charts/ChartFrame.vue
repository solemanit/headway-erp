<script setup lang="ts">
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';

/** Shared wrapper: accessible label, loading skeleton and empty message for charts. */
defineProps<{
    title?: string;
    height: number | string;
    loading?: boolean;
    empty?: boolean;
    emptyText?: string;
}>();
</script>

<template>
    <figure
        class="w-full"
        :aria-label="title"
        :aria-busy="loading ? 'true' : undefined"
    >
        <SkeletonBlock
            v-if="loading"
            rounded="xl"
            :style="{
                height: typeof height === 'number' ? `${height}px` : height,
            }"
        />
        <div
            v-else-if="empty"
            class="flex items-center justify-center rounded-xl border border-dashed border-gray-200 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400"
            :style="{
                height: typeof height === 'number' ? `${height}px` : height,
            }"
        >
            {{ emptyText ?? 'No data for this period.' }}
        </div>
        <div v-else class="-mx-1 custom-scrollbar overflow-x-auto px-1">
            <slot />
        </div>
    </figure>
</template>
