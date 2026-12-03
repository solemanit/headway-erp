<script setup lang="ts">
import {
    CircleCheck,
    CircleX,
    Info,
    TriangleExclamationPoint,
    X,
} from '@lucide/vue';
import { computed, ref, type Component } from 'vue';
import { cn } from '@/utils/cn';

/** <AppAlert variant="warning" title="Period closed">Entries dated in November can no longer be posted.</AppAlert> */
const props = withDefaults(
    defineProps<{
        variant?: 'info' | 'success' | 'warning' | 'error';
        title?: string;
        dismissible?: boolean;
        icon?: Component;
        class?: string;
    }>(),
    { variant: 'info' },
);

const emit = defineEmits<{ dismiss: [] }>();
defineSlots<{ default?(): unknown; actions?(): unknown }>();

const visible = ref(true);

const STYLES = {
    info: 'border-blue-light-500 bg-blue-light-50 dark:border-blue-light-500/30 dark:bg-blue-light-500/15',
    success:
        'border-success-500 bg-success-50 dark:border-success-500/30 dark:bg-success-500/15',
    warning:
        'border-warning-500 bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/15',
    error: 'border-error-500 bg-error-50 dark:border-error-500/30 dark:bg-error-500/15',
} as const;

const ICON_COLORS = {
    info: 'text-blue-light-500',
    success: 'text-success-500',
    warning: 'text-warning-500 dark:text-orange-400',
    error: 'text-error-500',
} as const;

const ICONS = {
    info: Info,
    success: CircleCheck,
    warning: TriangleExclamationPoint,
    error: CircleX,
} as const;

const iconComponent = computed(() => props.icon ?? ICONS[props.variant]);
const role = computed(() =>
    props.variant === 'error' || props.variant === 'warning'
        ? 'alert'
        : 'status',
);

function dismiss(): void {
    visible.value = false;
    emit('dismiss');
}
</script>

<template>
    <div
        v-if="visible"
        :role="role"
        :class="
            cn('flex gap-3 rounded-xl border p-4', STYLES[variant], props.class)
        "
    >
        <component
            :is="iconComponent"
            :class="cn('mt-0.5 size-5 shrink-0', ICON_COLORS[variant])"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-1">
            <h4
                v-if="title"
                class="mb-1 text-sm font-semibold text-gray-800 dark:text-white/90"
            >
                {{ title }}
            </h4>
            <div class="text-sm text-gray-600 dark:text-gray-300">
                <slot />
            </div>
            <div v-if="$slots.actions" class="mt-3 flex flex-wrap gap-2">
                <slot name="actions" />
            </div>
        </div>
        <button
            v-if="dismissible"
            type="button"
            class="-mt-1 -mr-1 flex size-7 shrink-0 items-center justify-center rounded-md text-gray-500 hover:bg-black/5 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200"
            aria-label="Dismiss"
            @click="dismiss"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
