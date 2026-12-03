<script setup lang="ts">
import { computed } from 'vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import { auditEventTone, eventLabel } from './auditOptions';

/** "invoice.cancelled" → red "Invoice Cancelled" badge (raw name in the tooltip). */
const props = defineProps<{
    event: string;
    label?: string | null;
}>();

const tone = computed(() => auditEventTone(props.event));
const text = computed(() => props.label || eventLabel(props.event));
</script>

<template>
    <AppBadge :tone="tone" :title="event" :data-tone="tone">{{
        text
    }}</AppBadge>
</template>
