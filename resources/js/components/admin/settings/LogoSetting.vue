<script setup lang="ts">
import { ImageIcon, ImageUp, Trash, Upload, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { removeLogo, uploadLogo } from '@/api/settings';
import { isApiError } from '@/api/types';
import { confirmAction } from '@/components/admin/errors';
import AppButton from '@/components/ui/AppButton.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import type { SettingsGroups } from '@/types/settings';
import { formatFileSize } from '@/utils/format';
import { validateFile } from '@/utils/files';

/**
 * Institute logo: pick → preview → upload (POST /settings/logo, progress),
 * or remove (PUT /settings { logo_path: null }).
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        url: string | null;
        /** image_max_size_mb setting (the server enforces the same limit). */
        maxSizeMb?: number;
        readonly?: boolean;
        instituteName?: string;
    }>(),
    { label: 'Logo', maxSizeMb: 2, readonly: false, instituteName: '' },
);

const emit = defineEmits<{
    uploaded: [url: string | null];
    removed: [groups: SettingsGroups];
}>();

const ACCEPT = '.jpg,.jpeg,.png,.webp';

const toast = useToast();
const { confirm } = useConfirm();

const input = ref<HTMLInputElement | null>(null);
const pending = ref<File | null>(null);
const previewUrl = ref<string | null>(null);
const uploading = ref(false);
const progress = ref(0);
const error = ref<string | null>(null);

const shownUrl = computed(() => previewUrl.value ?? props.url);
const busy = computed(() => uploading.value);

function revokePreview(): void {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
    previewUrl.value = null;
}

function clearPending(): void {
    revokePreview();
    pending.value = null;
    progress.value = 0;
    if (input.value) {
        input.value.value = '';
    }
}

watch(
    () => props.url,
    () => {
        // A new server URL replaces any local preview.
        if (!uploading.value) {
            clearPending();
        }
    },
);

onBeforeUnmount(revokePreview);

function choose(): void {
    if (!busy.value) {
        input.value?.click();
    }
}

function onFileChange(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) {
        return;
    }
    const message = validateFile(file, {
        accept: ACCEPT,
        maxSizeMb: props.maxSizeMb,
    });
    if (message) {
        error.value = message;
        clearPending();
        return;
    }
    error.value = null;
    revokePreview();
    pending.value = file;
    previewUrl.value = URL.createObjectURL(file);
}

async function upload(): Promise<void> {
    const file = pending.value;
    if (!file || uploading.value) {
        return;
    }
    uploading.value = true;
    progress.value = 0;
    error.value = null;
    try {
        const response = await uploadLogo(file, (percent) => {
            progress.value = percent;
        });
        toast.success(response.message || 'Logo uploaded.');
        uploading.value = false;
        clearPending();
        emit('uploaded', response.data.logo_url);
    } catch (caught: unknown) {
        if (isApiError(caught)) {
            // 403/5xx/network errors are already announced by the HTTP layer.
            error.value =
                caught.errors?.logo?.[0] ??
                (caught.status === 422 || caught.status === 413
                    ? caught.message
                    : 'The logo could not be uploaded. Please try again.');
        } else {
            error.value = 'The logo could not be uploaded. Please try again.';
        }
    } finally {
        uploading.value = false;
    }
}

async function remove(): Promise<void> {
    const outcome: { groups: SettingsGroups | null; message: string | null } = {
        groups: null,
        message: null,
    };
    const confirmed = await confirm({
        title: 'Remove the logo?',
        message:
            'The institute name will be shown instead of the logo in the app, on the sign-in page and on printed documents.',
        confirmText: 'Remove logo',
        variant: 'danger',
        icon: Trash,
        onConfirm: confirmAction(async () => {
            const response = await removeLogo();
            outcome.groups = response.data;
            outcome.message = response.message;
        }),
    });
    if (confirmed && outcome.groups) {
        toast.success('Logo removed.');
        emit('removed', outcome.groups);
    }
}
</script>

<template>
    <div class="min-w-0">
        <span
            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400"
            >{{ label }}</span
        >
        <div
            class="flex flex-col gap-4 rounded-xl border border-gray-200 p-4 sm:flex-row sm:items-center dark:border-gray-800"
        >
            <div
                class="flex h-24 w-full shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed border-gray-300 bg-gray-50 p-2 sm:w-44 dark:border-gray-700 dark:bg-white/[0.03]"
            >
                <img
                    v-if="shownUrl"
                    :src="shownUrl"
                    :alt="
                        previewUrl
                            ? 'Preview of the new logo'
                            : `${instituteName || 'Institute'} logo`
                    "
                    class="max-h-full max-w-full object-contain"
                />
                <span
                    v-else
                    class="flex flex-col items-center gap-1 text-theme-xs text-gray-400 dark:text-gray-500"
                >
                    <ImageIcon class="size-6" aria-hidden="true" />
                    No logo
                </span>
            </div>

            <div class="min-w-0 flex-1 space-y-3">
                <p
                    v-if="pending"
                    class="text-sm text-gray-700 dark:text-gray-300"
                >
                    <span class="font-medium">{{ pending.name }}</span>
                    <span class="text-gray-500 dark:text-gray-400">
                        · {{ formatFileSize(pending.size) }} · not saved
                        yet</span
                    >
                </p>
                <p v-else class="text-sm text-gray-500 dark:text-gray-400">
                    JPG, PNG or WebP, up to {{ maxSizeMb }} MB. Shown in the
                    sidebar, on the sign-in page and on receipts and invoices.
                </p>

                <div
                    v-if="uploading"
                    class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                    role="progressbar"
                    :aria-valuenow="progress"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Upload progress"
                >
                    <div
                        class="h-full rounded-full bg-brand-500 transition-all"
                        :style="{ width: `${progress}%` }"
                    />
                </div>

                <p
                    v-if="error"
                    class="text-theme-xs text-error-500"
                    role="alert"
                >
                    {{ error }}
                </p>

                <div v-if="!readonly" class="flex flex-wrap items-center gap-2">
                    <template v-if="pending">
                        <AppButton
                            size="sm"
                            :icon="Upload"
                            :loading="uploading"
                            @click="upload"
                            >Upload logo</AppButton
                        >
                        <AppButton
                            size="sm"
                            variant="outline"
                            :icon="X"
                            :disabled="uploading"
                            @click="clearPending"
                            >Cancel</AppButton
                        >
                    </template>
                    <template v-else>
                        <AppButton
                            size="sm"
                            variant="outline"
                            :icon="ImageUp"
                            @click="choose"
                            >{{
                                url ? 'Replace logo' : 'Choose image'
                            }}</AppButton
                        >
                        <AppButton
                            v-if="url"
                            size="sm"
                            variant="ghost"
                            :icon="Trash"
                            class="text-error-600 hover:text-error-700 dark:text-error-400"
                            @click="remove"
                            >Remove</AppButton
                        >
                    </template>
                </div>
                <input
                    ref="input"
                    type="file"
                    :accept="ACCEPT"
                    class="sr-only"
                    tabindex="-1"
                    aria-hidden="true"
                    @change="onFileChange"
                />
            </div>
        </div>
    </div>
</template>
