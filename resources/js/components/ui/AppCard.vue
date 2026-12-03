<script setup lang="ts">
import { cn } from '@/utils/cn';

/**
 * TailAdmin card. <AppCard title="Recent payments" description="Last 30 days"><template #actions>…</template>…</AppCard>
 */
withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        padding?: 'none' | 'sm' | 'md';
        /** Heading level for the title (default h3). */
        headingLevel?: 'h2' | 'h3' | 'h4';
        bodyClass?: string;
        class?: string;
    }>(),
    { padding: 'md', headingLevel: 'h3' },
);

defineSlots<{
    default?(): unknown;
    header?(): unknown;
    actions?(): unknown;
    footer?(): unknown;
}>();

const PADDING = {
    none: '',
    sm: 'p-4',
    md: 'p-5 sm:p-6',
} as const;
</script>

<template>
    <section
        :class="
            cn(
                'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]',
                $props.class,
            )
        "
    >
        <header
            v-if="title || $slots.header || $slots.actions"
            class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800"
        >
            <slot name="header">
                <div class="min-w-0">
                    <component
                        :is="headingLevel"
                        class="text-base font-semibold text-gray-800 dark:text-white/90"
                    >
                        {{ title }}
                    </component>
                    <p
                        v-if="description"
                        class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                    >
                        {{ description }}
                    </p>
                </div>
            </slot>
            <div
                v-if="$slots.actions"
                class="flex flex-wrap items-center gap-2"
            >
                <slot name="actions" />
            </div>
        </header>
        <div :class="cn(PADDING[padding], bodyClass)">
            <slot />
        </div>
        <footer
            v-if="$slots.footer"
            class="border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800"
        >
            <slot name="footer" />
        </footer>
    </section>
</template>
