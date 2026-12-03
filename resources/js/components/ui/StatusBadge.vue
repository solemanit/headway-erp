<script setup lang="ts">
import { computed } from 'vue';
import { humanize } from '@/utils/format';
import { statusTone } from '@/utils/status';
import AppBadge from './AppBadge.vue';
import type { StatusTone } from './types';

/**
 * <StatusBadge :status="invoice.status" :label="invoice.status_label" />
 * Colour comes from the shared status map (utils/status.ts); `tone` overrides it.
 */
const props = withDefaults(
    defineProps<{
        status: string | null | undefined;
        /** Display label (e.g. the API's `status_label`); defaults to the humanised status. */
        label?: string | null;
        tone?: StatusTone;
        size?: 'sm' | 'md';
        dot?: boolean;
    }>(),
    { size: 'sm', dot: true },
);

const resolvedTone = computed<StatusTone>(
    () => props.tone ?? statusTone(props.status),
);
const text = computed(() => props.label || humanize(props.status) || '—');
</script>

<template>
    <AppBadge
        :tone="resolvedTone"
        :size="size"
        :dot="dot"
        :data-tone="resolvedTone"
    >
        {{ text }}
    </AppBadge>
</template>
