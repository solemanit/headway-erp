<script setup lang="ts">
import {
    CloudUpload,
    File as FileIcon,
    FileArchive,
    FileImage,
    FileSpreadsheet,
    FileText,
    Trash,
    TriangleExclamationPoint,
} from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { cn } from '@/utils/cn';
import { describeAccept, fileExtension, validateFile } from '@/utils/files';
import { formatFileSize } from '@/utils/format';
import { firstError, type FieldError, type RejectedFile } from './types';

/**
 * Drag & drop uploader. The model is the list of selected File objects; the
 * parent uploads them (postForm) and may pass `progress` (0–100) meanwhile.
 *
 * <FileUploader v-model="files" accept=".pdf,.docx" :max-size-mb="20" multiple :error="form.errors.files" />
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        hint?: string;
        /** Same syntax as the input accept attribute: ".pdf,.docx,image/*". */
        accept?: string;
        maxSizeMb?: number;
        multiple?: boolean;
        /** Maximum number of files (multiple mode). */
        maxFiles?: number;
        disabled?: boolean;
        required?: boolean;
        /** Upload progress 0–100 while uploading; null hides the bar. */
        progress?: number | null;
        uploading?: boolean;
        error?: FieldError;
        id?: string;
        class?: string;
    }>(),
    { progress: null },
);

const model = defineModel<File[]>({ default: () => [] });
const emit = defineEmits<{
    rejected: [files: RejectedFile[]];
    added: [files: File[]];
}>();

const generatedId = useId();
const inputId = computed(() => props.id ?? `uploader-${generatedId}`);
const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
const rejected = ref<RejectedFile[]>([]);
let dragDepth = 0;

const serverError = computed(() => firstError(props.error));
const acceptedText = computed(() => describeAccept(props.accept));
const isBusy = computed(() => props.disabled || props.uploading);

const helpText = computed(() => {
    const parts: string[] = [];
    if (acceptedText.value) {
        parts.push(acceptedText.value);
    }
    if (props.maxSizeMb) {
        parts.push(
            `up to ${props.maxSizeMb} MB${props.multiple ? ' each' : ''}`,
        );
    }
    if (props.multiple && props.maxFiles) {
        parts.push(`max ${props.maxFiles} files`);
    }
    return parts.join(' · ');
});

function addFiles(list: FileList | File[] | null): void {
    if (!list || isBusy.value) {
        return;
    }
    const incoming = Array.from(list);
    const accepted: File[] = [];
    const errors: RejectedFile[] = [];

    for (const file of incoming) {
        const reason = validateFile(file, {
            accept: props.accept,
            maxSizeMb: props.maxSizeMb,
        });
        if (reason) {
            errors.push({ file, reason });
        } else {
            accepted.push(file);
        }
    }

    let next: File[];
    if (props.multiple) {
        const existing = model.value.filter(
            (file) =>
                !accepted.some(
                    (added) =>
                        added.name === file.name && added.size === file.size,
                ),
        );
        next = [...existing, ...accepted];
        if (props.maxFiles && next.length > props.maxFiles) {
            for (const file of next.slice(props.maxFiles)) {
                errors.push({
                    file,
                    reason: `“${file.name}” was not added: at most ${props.maxFiles} files are allowed.`,
                });
            }
            next = next.slice(0, props.maxFiles);
        }
    } else {
        next = accepted.length > 0 ? [accepted[0] as File] : model.value;
        if (accepted.length > 1) {
            for (const file of accepted.slice(1)) {
                errors.push({
                    file,
                    reason: `“${file.name}” was not added: only one file can be uploaded.`,
                });
            }
        }
    }

    rejected.value = errors;
    if (errors.length > 0) {
        emit('rejected', errors);
    }
    if (accepted.length > 0) {
        model.value = next;
        emit('added', accepted);
    }
}

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    addFiles(target.files);
    target.value = '';
}

function onDragEnter(): void {
    dragDepth += 1;
    dragging.value = !isBusy.value;
}

function onDragLeave(): void {
    dragDepth = Math.max(0, dragDepth - 1);
    if (dragDepth === 0) {
        dragging.value = false;
    }
}

function onDrop(event: DragEvent): void {
    dragDepth = 0;
    dragging.value = false;
    addFiles(event.dataTransfer?.files ?? null);
}

function remove(index: number): void {
    model.value = model.value.filter((_, position) => position !== index);
    rejected.value = [];
}

function browse(): void {
    if (!isBusy.value) {
        input.value?.click();
    }
}

function iconFor(file: File) {
    const extension = fileExtension(file.name);
    if (file.type.startsWith('image/')) {
        return FileImage;
    }
    if (['xls', 'xlsx', 'csv'].includes(extension)) {
        return FileSpreadsheet;
    }
    if (['zip', 'rar', '7z'].includes(extension)) {
        return FileArchive;
    }
    if (['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt'].includes(extension)) {
        return FileText;
    }
    return FileIcon;
}

defineExpose({ browse, clearRejected: () => (rejected.value = []) });
</script>

<template>
    <div :class="cn('w-full', props.class)">
        <p
            v-if="label"
            :id="`${inputId}-label`"
            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400"
        >
            {{ label }}
            <span
                v-if="required"
                class="ml-0.5 text-error-500"
                aria-hidden="true"
                >*</span
            >
        </p>

        <div
            role="button"
            :tabindex="isBusy ? -1 : 0"
            :aria-disabled="isBusy ? 'true' : undefined"
            :aria-labelledby="label ? `${inputId}-label` : undefined"
            :aria-label="label ? undefined : 'Upload files'"
            :aria-describedby="`${inputId}-help`"
            :class="
                cn(
                    'flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed px-6 py-8 text-center transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500',
                    dragging
                        ? 'border-brand-500 bg-brand-25 dark:bg-brand-500/10'
                        : 'border-gray-300 bg-gray-50 hover:border-brand-400 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-brand-700',
                    serverError && 'border-error-300 dark:border-error-700',
                    isBusy && 'cursor-not-allowed opacity-60',
                )
            "
            @click="browse"
            @keydown.enter.prevent="browse"
            @keydown.space.prevent="browse"
            @dragenter.prevent="onDragEnter"
            @dragover.prevent
            @dragleave.prevent="onDragLeave"
            @drop.prevent="onDrop"
        >
            <span
                class="mb-3 flex size-12 items-center justify-center rounded-full bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-400"
                aria-hidden="true"
            >
                <CloudUpload class="size-6" />
            </span>
            <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                {{
                    dragging
                        ? 'Drop files to add them'
                        : 'Drag & drop files here'
                }}
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                or
                <span
                    class="font-medium text-brand-500 underline underline-offset-2"
                    >browse</span
                >
                your computer
            </p>
            <p
                :id="`${inputId}-help`"
                class="mt-2 text-theme-xs text-gray-500 dark:text-gray-400"
            >
                {{ hint ?? helpText }}
            </p>
            <input
                :id="inputId"
                ref="input"
                type="file"
                class="sr-only"
                tabindex="-1"
                :accept="accept"
                :multiple="multiple"
                :disabled="isBusy"
                data-testid="file-input"
                @change="onChange"
                @click.stop
            />
        </div>

        <ul
            v-if="model.length > 0"
            class="mt-3 space-y-2"
            aria-label="Selected files"
        >
            <li
                v-for="(file, index) in model"
                :key="`${file.name}-${file.size}-${index}`"
                class="flex items-center gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2.5 dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400"
                    aria-hidden="true"
                >
                    <component :is="iconFor(file)" class="size-5" />
                </span>
                <span class="min-w-0 flex-1">
                    <span
                        class="block truncate text-sm font-medium text-gray-800 dark:text-white/90"
                        >{{ file.name }}</span
                    >
                    <span
                        class="block text-theme-xs text-gray-500 dark:text-gray-400"
                        >{{ formatFileSize(file.size) }}</span
                    >
                </span>
                <button
                    type="button"
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-error-50 hover:text-error-600 disabled:cursor-not-allowed disabled:opacity-50 dark:text-gray-400 dark:hover:bg-error-500/10 dark:hover:text-error-400"
                    :aria-label="`Remove ${file.name}`"
                    :disabled="isBusy"
                    @click="remove(index)"
                >
                    <Trash class="size-4" aria-hidden="true" />
                </button>
            </li>
        </ul>

        <div
            v-if="progress !== null && progress !== undefined"
            class="mt-3"
            role="progressbar"
            :aria-valuenow="progress"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-label="Upload progress"
        >
            <div
                class="mb-1 flex justify-between text-theme-xs text-gray-500 dark:text-gray-400"
            >
                <span>{{
                    progress >= 100 ? 'Processing…' : 'Uploading…'
                }}</span>
                <span>{{ progress }}%</span>
            </div>
            <div
                class="h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800"
            >
                <div
                    class="h-full rounded-full bg-brand-500 transition-[width] duration-200"
                    :style="{ width: `${progress}%` }"
                />
            </div>
        </div>

        <ul
            v-if="rejected.length > 0"
            class="mt-3 space-y-1"
            role="alert"
            data-testid="rejected-files"
        >
            <li
                v-for="item in rejected"
                :key="`${item.file.name}-${item.file.size}`"
                class="flex items-start gap-1.5 text-theme-xs text-error-600 dark:text-error-400"
            >
                <TriangleExclamationPoint
                    class="mt-0.5 size-3.5 shrink-0"
                    aria-hidden="true"
                />
                {{ item.reason }}
            </li>
        </ul>

        <p
            v-if="serverError"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ serverError }}
        </p>
    </div>
</template>
