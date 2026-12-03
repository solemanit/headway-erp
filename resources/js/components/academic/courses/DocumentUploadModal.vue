<script setup lang="ts">
import { Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { uploadCourseDocuments } from '@/api/academic';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import FileUploader from '@/components/ui/FileUploader.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import { useForm } from '@/composables/useForm';
import type { CourseDocument, CourseModule } from '@/types/academic';
import { formatFileSize, pluralize } from '@/utils/format';
import {
    buildUploadPayload,
    defaultDocumentTitle,
    DOCUMENT_ACCEPT,
    DOCUMENT_MAX_FILES,
    DOCUMENT_MAX_MB,
    fileErrors,
    fileKey,
    generalUploadError,
    moduleOptions,
    pruneTitles,
} from './documentUpload';

/**
 * Upload 1–10 course documents at once: a title per file (defaults to the
 * file name), one optional module and description for all of them, with
 * upload progress.
 */
const props = withDefaults(
    defineProps<{
        courseId: number;
        modules?: readonly CourseModule[];
        /** Preselected module (e.g. the module the list is filtered by). */
        defaultModuleId?: number | null;
    }>(),
    { modules: () => [], defaultModuleId: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ uploaded: [documents: CourseDocument[]] }>();

const form = useForm({
    files: [] as File[],
    titles: {} as Record<string, string>,
    description: '',
    course_module_id: null as number | string | null,
});
const progress = ref<number | null>(null);

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.data.files = [];
        form.data.titles = {};
        form.data.description = '';
        form.data.course_module_id = props.defaultModuleId;
        form.setDefaults();
        form.clearErrors();
        progress.value = null;
    },
    { immediate: true },
);

// Removing a file drops its title.
watch(
    () => form.data.files,
    (files) => {
        form.data.titles = pruneTitles(files, form.data.titles);
    },
);

const options = computed(() => [
    { value: '', label: 'No module' },
    ...moduleOptions(props.modules),
]);

const moduleValue = computed({
    get: () =>
        form.data.course_module_id === null
            ? ''
            : String(form.data.course_module_id),
    set: (value: string | number | (string | number)[] | null | undefined) => {
        form.data.course_module_id =
            value === '' || value === null || value === undefined
                ? null
                : Array.isArray(value)
                  ? (value[0] ?? null)
                  : value;
    },
});

function titleOf(file: File): string {
    return form.data.titles[fileKey(file)] ?? '';
}

function setTitle(file: File, value: string | number | null | undefined): void {
    form.data.titles = {
        ...form.data.titles,
        [fileKey(file)]: String(value ?? ''),
    };
}

const generalError = computed(() => generalUploadError(form.errors));
const count = computed(() => form.data.files.length);

async function upload(): Promise<void> {
    if (form.processing) {
        return;
    }
    if (count.value === 0) {
        form.setErrors({ files: ['Select at least one file to upload.'] });
        return;
    }
    progress.value = 0;
    const result = await form.submit(
        (data) =>
            uploadCourseDocuments(
                props.courseId,
                buildUploadPayload(
                    data.files,
                    data.titles,
                    data.description,
                    data.course_module_id,
                ),
                (percent) => {
                    progress.value = percent;
                },
            ),
        {
            onFinish: () => {
                progress.value = null;
            },
        },
    );

    if (result) {
        emit('uploaded', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Upload documents"
        :description="`Add up to ${DOCUMENT_MAX_FILES} files at a time. Students never see these files; staff with access to course documents can.`"
        size="xl"
        :persistent="form.processing"
    >
        <form
            id="course-document-upload"
            class="space-y-5"
            novalidate
            @submit.prevent="upload"
        >
            <FileUploader
                v-model="form.data.files"
                label="Files"
                :accept="DOCUMENT_ACCEPT"
                :max-size-mb="DOCUMENT_MAX_MB"
                :max-files="DOCUMENT_MAX_FILES"
                :progress="progress"
                :uploading="form.processing"
                :error="generalError"
                multiple
                required
            />

            <fieldset v-if="count > 0" class="space-y-3">
                <legend
                    class="mb-1.5 text-sm font-medium text-gray-700 dark:text-gray-400"
                >
                    Titles
                    <span class="font-normal text-gray-500 dark:text-gray-400"
                        >— leave empty to use the file name</span
                    >
                </legend>
                <div
                    v-for="(file, index) in form.data.files"
                    :key="fileKey(file)"
                    class="rounded-xl border border-gray-200 p-3 dark:border-gray-800"
                >
                    <FormInput
                        :model-value="titleOf(file)"
                        :label="`Title for ${file.name}`"
                        :placeholder="defaultDocumentTitle(file.name)"
                        :maxlength="200"
                        :disabled="form.processing"
                        :error="fileErrors(form.errors, index).title"
                        :hint="`${file.name} · ${formatFileSize(file.size)}`"
                        size="sm"
                        @update:model-value="setTitle(file, $event)"
                    />
                    <p
                        v-if="fileErrors(form.errors, index).file"
                        class="mt-1.5 text-theme-xs text-error-500"
                        role="alert"
                    >
                        {{ fileErrors(form.errors, index).file }}
                    </p>
                </div>
            </fieldset>

            <FormSelect
                v-model="moduleValue"
                label="Module"
                :options="options"
                :error="form.errors.course_module_id"
                :disabled="form.processing"
                hint="Applies to every file in this upload."
            />
            <FormTextarea
                v-model="form.data.description"
                label="Description"
                placeholder="Optional notes shown with each document"
                :rows="3"
                :maxlength="2000"
                :disabled="form.processing"
                :error="form.errors.description"
            />
        </form>

        <template #footer>
            <AppButton
                variant="outline"
                :disabled="form.processing"
                @click="open = false"
                >Cancel</AppButton
            >
            <AppButton
                type="submit"
                form="course-document-upload"
                :icon="Upload"
                :loading="form.processing"
                :disabled="count === 0"
            >
                {{
                    count > 1
                        ? `Upload ${pluralize(count, 'file')}`
                        : 'Upload file'
                }}
            </AppButton>
        </template>
    </AppModal>
</template>
