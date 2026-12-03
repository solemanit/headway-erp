<script setup lang="ts">
import { EyeOff } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/utils/cn';
import { formatAuditValue } from './auditDiff';

/** One value in the audit diff / metadata tables. */
const props = withDefaults(
    defineProps<{
        value: unknown;
        present?: boolean;
        class?: string;
    }>(),
    { present: true },
);

const formatted = computed(() => formatAuditValue(props.value, props.present));
</script>

<template>
    <pre
        v-if="formatted.kind === 'json'"
        :class="
            cn(
                'custom-scrollbar max-h-48 overflow-auto rounded-lg bg-gray-50 p-2 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-gray-700 dark:bg-white/[0.04] dark:text-gray-300',
                props.class,
            )
        "
        >{{ formatted.text }}</pre>
    <span
        v-else-if="formatted.kind === 'masked'"
        :class="
            cn(
                'inline-flex items-center gap-1 text-gray-500 italic dark:text-gray-400',
                props.class,
            )
        "
    >
        <EyeOff class="size-3.5" aria-hidden="true" />
        {{ formatted.text }}
    </span>
    <span
        v-else
        :class="
            cn(
                'break-words',
                (formatted.kind === 'missing' ||
                    formatted.kind === 'null' ||
                    formatted.kind === 'empty') &&
                    'text-gray-400 italic dark:text-gray-500',
                (formatted.kind === 'boolean' || formatted.kind === 'number') &&
                    'font-mono text-theme-xs',
                props.class,
            )
        "
        >{{ formatted.text }}</span
    >
</template>
