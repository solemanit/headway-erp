<script setup lang="ts">
import { BookOpen, Trash, Undo2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppButton from '@/components/ui/AppButton.vue';
import FileUploader from '@/components/ui/FileUploader.vue';
import type { FieldError } from '@/components/ui/types';
import { THUMBNAIL_ACCEPT, THUMBNAIL_MAX_MB } from './courseForm';

/**
 * Course thumbnail for the course form: choose a new image (previewed
 * locally), keep the current one or mark it for removal. The image is sent
 * with the form; `remove` becomes remove_thumbnail=1 on update.
 */
const props = withDefaults(
    defineProps<{
        /** Current thumbnail (edit form), from the resource's thumbnail_url. */
        currentUrl?: string | null;
        progress?: number | null;
        uploading?: boolean;
        disabled?: boolean;
        error?: FieldError;
    }>(),
    {
        currentUrl: null,
        progress: null,
        uploading: false,
        disabled: false,
    },
);

const files = defineModel<File[]>('file', { default: () => [] });
const remove = defineModel<boolean>('remove', { default: false });

const previewUrl = ref<string | null>(null);

watch(
    () => files.value[0] ?? null,
    (file) => {
        if (previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
        }
        previewUrl.value = file ? URL.createObjectURL(file) : null;
        if (file) {
            // A new image replaces the current one; never send both.
            remove.value = false;
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

const state = computed<'new' | 'current' | 'removed' | 'none'>(() => {
    if (files.value.length > 0) {
        return 'new';
    }
    if (props.currentUrl) {
        return remove.value ? 'removed' : 'current';
    }
    return 'none';
});

const shownUrl = computed(() => {
    if (previewUrl.value) {
        return previewUrl.value;
    }
    return state.value === 'current' ? props.currentUrl : null;
});

const caption = computed(() => {
    switch (state.value) {
        case 'new':
            return props.currentUrl
                ? 'New image — replaces the current thumbnail when you save.'
                : 'New image — uploaded when you save.';
        case 'current':
            return 'Current thumbnail.';
        case 'removed':
            return 'The current thumbnail will be removed when you save.';
        default:
            return 'No thumbnail yet. Courses without one show a placeholder.';
    }
});

const failed = ref(false);
watch(shownUrl, () => {
    failed.value = false;
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div
                class="flex aspect-video w-full max-w-60 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <img
                    v-if="shownUrl && !failed"
                    :src="shownUrl"
                    :alt="
                        state === 'new'
                            ? 'Preview of the new thumbnail'
                            : 'Current course thumbnail'
                    "
                    class="size-full object-cover"
                    @error="failed = true"
                />
                <BookOpen
                    v-else
                    class="size-10 text-gray-300 dark:text-gray-600"
                    aria-hidden="true"
                />
            </div>
            <div class="min-w-0 space-y-2">
                <p
                    class="text-sm text-gray-600 dark:text-gray-300"
                    aria-live="polite"
                >
                    {{ caption }}
                </p>
                <AppButton
                    v-if="state === 'current'"
                    size="sm"
                    variant="ghost"
                    :icon="Trash"
                    :disabled="disabled || uploading"
                    class="text-error-600 hover:text-error-700 dark:text-error-400"
                    @click="remove = true"
                    >Remove thumbnail</AppButton
                >
                <AppButton
                    v-else-if="state === 'removed'"
                    size="sm"
                    variant="outline"
                    :icon="Undo2"
                    :disabled="disabled || uploading"
                    @click="remove = false"
                    >Keep current thumbnail</AppButton
                >
            </div>
        </div>

        <FileUploader
            v-model="files"
            label="Upload image"
            :accept="THUMBNAIL_ACCEPT"
            :max-size-mb="THUMBNAIL_MAX_MB"
            :progress="progress"
            :uploading="uploading"
            :disabled="disabled"
            :error="error"
            hint="JPG, PNG or WebP, up to 2 MB. A 16:9 image works best."
        />
    </div>
</template>
