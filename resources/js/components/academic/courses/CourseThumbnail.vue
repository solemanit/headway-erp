<script setup lang="ts">
import { BookOpen } from '@lucide/vue';
import { ref, watch } from 'vue';
import { cn } from '@/utils/cn';

/**
 * Course cover image with a neutral placeholder (no image or a broken URL).
 * Decorative by default because the course code/name is shown next to it.
 */
const props = withDefaults(
    defineProps<{
        url?: string | null;
        /** Alt text; leave empty when the name is shown beside the image. */
        alt?: string;
        size?: 'sm' | 'md' | 'lg';
        class?: string;
    }>(),
    { url: null, alt: '', size: 'md' },
);

const failed = ref(false);
watch(
    () => props.url,
    () => {
        failed.value = false;
    },
);

const SIZES = {
    sm: 'h-9 w-12 rounded-md',
    md: 'h-11 w-16 rounded-lg',
    lg: 'h-20 w-28 rounded-xl sm:h-24 sm:w-36',
} as const;

const ICON_SIZES = { sm: 'size-4', md: 'size-5', lg: 'size-8' } as const;
</script>

<template>
    <div
        :class="
            cn(
                'flex shrink-0 items-center justify-center overflow-hidden border border-gray-200 bg-gray-50 text-gray-400 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-500',
                SIZES[size],
                props.class,
            )
        "
    >
        <img
            v-if="url && !failed"
            :src="url"
            :alt="alt"
            class="size-full object-cover"
            loading="lazy"
            @error="failed = true"
        />
        <BookOpen v-else :class="ICON_SIZES[size]" aria-hidden="true" />
    </div>
</template>
