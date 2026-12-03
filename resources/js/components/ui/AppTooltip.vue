<script setup lang="ts">
import {
    TooltipArrow,
    TooltipContent,
    TooltipPortal,
    TooltipRoot,
    TooltipTrigger,
} from 'reka-ui';

/**
 * <AppTooltip content="Download PDF"><AppButton :icon="Download" aria-label="Download PDF" /></AppTooltip>
 * The trigger keeps its own accessible name; the tooltip is supplementary.
 * Requires the TooltipProvider mounted in App.vue.
 */
withDefaults(
    defineProps<{
        content: string;
        side?: 'top' | 'right' | 'bottom' | 'left';
        disabled?: boolean;
    }>(),
    { side: 'top' },
);
</script>

<template>
    <slot v-if="disabled" />
    <TooltipRoot v-else>
        <TooltipTrigger as-child>
            <slot />
        </TooltipTrigger>
        <TooltipPortal>
            <TooltipContent
                :side="side"
                :side-offset="6"
                class="z-[99999] max-w-xs rounded-lg bg-gray-900 px-3 py-1.5 text-theme-xs font-medium text-white shadow-tooltip data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=delayed-open]:animate-in data-[state=delayed-open]:fade-in-0 dark:bg-white dark:text-gray-900"
            >
                {{ content }}
                <TooltipArrow
                    class="fill-gray-900 dark:fill-white"
                    :width="10"
                    :height="5"
                />
            </TooltipContent>
        </TooltipPortal>
    </TooltipRoot>
</template>
