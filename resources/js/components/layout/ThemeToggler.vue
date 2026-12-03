<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { useUiStore } from '@/stores/ui';
import { cn } from '@/utils/cn';

defineProps<{ class?: string }>();

const ui = useUiStore();
</script>

<template>
    <button
        type="button"
        :class="
            cn(
                'relative flex size-11 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white',
                $props.class,
            )
        "
        :aria-label="ui.isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        :aria-pressed="ui.isDark ? 'true' : 'false'"
        @click="ui.toggleTheme()"
    >
        <Sun v-if="ui.isDark" class="size-5" aria-hidden="true" />
        <Moon v-else class="size-5" aria-hidden="true" />
    </button>
</template>
