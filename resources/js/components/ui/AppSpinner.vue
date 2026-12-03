<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { cn } from '@/utils/cn';

withDefaults(
    defineProps<{
        /** Accessible label; omit when the spinner sits inside a labelled control. */
        label?: string;
        class?: string;
    }>(),
    {},
);
</script>

<template>
    <span
        :role="label ? 'status' : undefined"
        :aria-hidden="label ? undefined : 'true'"
        class="inline-flex items-center"
    >
        <LoaderCircle :class="cn('size-5 animate-spin', $props.class)" />
        <span v-if="label" class="sr-only">{{ label }}</span>
    </span>
</template>
