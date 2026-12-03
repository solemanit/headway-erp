<script setup lang="ts">
import { Trash, Undo2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppButton from '@/components/ui/AppButton.vue';
import FileUploader from '@/components/ui/FileUploader.vue';
import type { FieldError } from '@/components/ui/types';
import { initials } from '@/utils/format';

/**
 * Student photo for the registration/edit form: pick a new image (preview),
 * keep the current one, or mark it for removal. The file is sent with the
 * form (multipart); `remove` maps to remove_photo=1 on update.
 */
const props = withDefaults(
    defineProps<{
        /** Current photo (edit form), from the resource's photo_url. */
        currentUrl?: string | null;
        /** Student name, for the placeholder initials and alt text. */
        name?: string;
        progress?: number | null;
        uploading?: boolean;
        disabled?: boolean;
        error?: FieldError;
    }>(),
    {
        currentUrl: null,
        name: '',
        progress: null,
        uploading: false,
        disabled: false,
    },
);

const files = defineModel<File[]>('file', { default: () => [] });
const remove = defineModel<boolean>('remove', { default: false });

const ACCEPT = '.jpg,.jpeg,.png,.webp';

const previewUrl = ref<string | null>(null);

watch(
    () => files.value[0] ?? null,
    (file) => {
        if (previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
        }
        previewUrl.value = file ? URL.createObjectURL(file) : null;
        if (file) {
            // A new photo replaces the current one; never send both.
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

const shownUrl = computed(() => {
    if (previewUrl.value) {
        return previewUrl.value;
    }
    return props.currentUrl && !remove.value ? props.currentUrl : null;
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

const caption = computed(() => {
    switch (state.value) {
        case 'new':
            return props.currentUrl
                ? 'New photo — replaces the current one when you save.'
                : 'New photo — uploaded when you save.';
        case 'current':
            return 'Current photo.';
        case 'removed':
            return 'The current photo will be removed when you save.';
        default:
            return 'No photo yet.';
    }
});

const failed = ref(false);
watch(shownUrl, () => {
    failed.value = false;
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center gap-4">
            <div
                class="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <img
                    v-if="shownUrl && !failed"
                    :src="shownUrl"
                    :alt="
                        state === 'new'
                            ? 'Preview of the new photo'
                            : `Photo of ${name || 'the student'}`
                    "
                    class="size-full object-cover"
                    @error="failed = true"
                />
                <span
                    v-else
                    class="text-2xl font-semibold text-gray-400 dark:text-gray-500"
                    aria-hidden="true"
                    >{{ initials(name) || '?' }}</span
                >
            </div>
            <div class="min-w-0 space-y-2">
                <p class="text-sm text-gray-600 dark:text-gray-300">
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
                    >Remove photo</AppButton
                >
                <AppButton
                    v-else-if="state === 'removed'"
                    size="sm"
                    variant="outline"
                    :icon="Undo2"
                    :disabled="disabled || uploading"
                    @click="remove = false"
                    >Keep current photo</AppButton
                >
            </div>
        </div>

        <FileUploader
            v-model="files"
            :accept="ACCEPT"
            label="Upload a photo"
            hint="JPG, PNG or WebP, passport style. The size limit is set by the institute (2 MB by default)."
            :progress="progress"
            :uploading="uploading"
            :disabled="disabled"
            :error="error"
        />
    </div>
</template>
