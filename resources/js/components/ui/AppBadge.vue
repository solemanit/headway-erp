<script setup lang="ts">
import type { Component } from 'vue';
import { cn } from '@/utils/cn';
import type { StatusTone } from './types';
import { TONE_BADGE, TONE_DOT } from './variants';

/** Generic pill badge: <AppBadge tone="success">Paid</AppBadge> */
withDefaults(
    defineProps<{
        tone?: StatusTone;
        size?: 'sm' | 'md';
        /** Leading dot instead of / in addition to an icon. */
        dot?: boolean;
        icon?: Component;
        class?: string;
    }>(),
    { tone: 'gray', size: 'sm' },
);
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex w-fit shrink-0 items-center justify-center gap-1.5 rounded-full font-medium whitespace-nowrap',
                size === 'sm'
                    ? 'px-2.5 py-0.5 text-theme-xs'
                    : 'px-3 py-1 text-sm',
                TONE_BADGE[tone],
                $props.class,
            )
        "
    >
        <span
            v-if="dot"
            :class="cn('size-1.5 rounded-full', TONE_DOT[tone])"
            aria-hidden="true"
        />
        <component :is="icon" v-if="icon" class="size-3.5" aria-hidden="true" />
        <slot />
    </span>
</template>
