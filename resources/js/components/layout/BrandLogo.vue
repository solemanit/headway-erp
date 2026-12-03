<script setup lang="ts">
import { ref, watch } from 'vue';
import { useSettingsStore } from '@/stores/settings';
import { cn } from '@/utils/cn';

/**
 * Institute logo (from settings) with the Headway IT mark as fallback.
 * `compact` shows only the square mark (collapsed sidebar).
 */
const props = withDefaults(
    defineProps<{
        compact?: boolean;
        /** Light text for dark backgrounds (auth brand panel). */
        inverted?: boolean;
        showTagline?: boolean;
        class?: string;
    }>(),
    {},
);

const settings = useSettingsStore();
const logoFailed = ref(false);
watch(
    () => settings.logoUrl,
    () => {
        logoFailed.value = false;
    },
);
</script>

<template>
    <span :class="cn('inline-flex min-w-0 items-center gap-3', props.class)">
        <img
            v-if="settings.logoUrl && !logoFailed"
            :src="settings.logoUrl"
            :alt="compact ? settings.instituteName : ''"
            class="size-10 shrink-0 rounded-xl object-contain"
            @error="logoFailed = true"
        />
        <span
            v-else
            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-500 text-white shadow-theme-xs"
            aria-hidden="true"
        >
            <svg viewBox="0 0 32 32" class="size-6" fill="none">
                <path
                    d="M8 6v20M8 16h10M18 6v20"
                    stroke="currentColor"
                    stroke-width="3.2"
                    stroke-linecap="round"
                />
                <path
                    d="M22 11l4 5-4 5"
                    stroke="currentColor"
                    stroke-width="2.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    opacity="0.75"
                />
            </svg>
        </span>
        <span v-if="!compact" class="flex min-w-0 flex-col leading-tight">
            <span
                :class="
                    cn(
                        'truncate text-lg font-semibold tracking-tight',
                        inverted
                            ? 'text-white'
                            : 'text-gray-900 dark:text-white',
                    )
                "
            >
                {{ settings.instituteName }}
            </span>
            <span
                v-if="showTagline && settings.tagline"
                :class="
                    cn(
                        'truncate text-theme-xs',
                        inverted
                            ? 'text-white/60'
                            : 'text-gray-500 dark:text-gray-400',
                    )
                "
            >
                {{ settings.tagline }}
            </span>
        </span>
    </span>
</template>
