<script setup lang="ts">
import { Replace } from '@lucide/vue';
import { ref, watch } from 'vue';
import { replaceCourseDocument } from '@/api/academic';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import FileUploader from '@/components/ui/FileUploader.vue';
import { useForm } from '@/composables/useForm';
import type { CourseDocument } from '@/types/academic';
import { DOCUMENT_ACCEPT, DOCUMENT_MAX_MB } from './documentUpload';

/**
 * Upload a new version of a document's file. The title, module and
 * description stay; the version number goes up by one.
 */
const props = defineProps<{ document: CourseDocument | null }>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ replaced: [document: CourseDocument] }>();

const form = useForm({ file: [] as File[] });
const progress = ref<number | null>(null);

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.data.file = [];
        form.setDefaults();
        form.clearErrors();
        progress.value = null;
    },
    { immediate: true },
);

async function replace(): Promise<void> {
    const document = props.document;
    const file = form.data.file[0];
    if (form.processing || !document) {
        return;
    }
    if (!file) {
        form.setErrors({ file: ['Select the new file.'] });
        return;
    }
    progress.value = 0;
    const result = await form.submit(
        () =>
            replaceCourseDocument(document.id, file, (percent) => {
                progress.value = percent;
            }),
        {
            onFinish: () => {
                progress.value = null;
            },
        },
    );

    if (result) {
        emit('replaced', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Replace file"
        :description="
            document
                ? `Upload a new version of “${document.title}”. Its title, module and description stay the same.`
                : undefined
        "
        size="lg"
        :persistent="form.processing"
    >
        <form
            id="course-document-replace"
            class="space-y-5"
            novalidate
            @submit.prevent="replace"
        >
            <div
                v-if="document"
                class="flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <span class="text-gray-500 dark:text-gray-400">Current:</span>
                <span
                    class="min-w-0 truncate font-medium text-gray-800 dark:text-white/90"
                    >{{ document.original_name }}</span
                >
                <span class="text-gray-500 dark:text-gray-400">{{
                    document.size_label
                }}</span>
                <AppBadge tone="gray">v{{ document.version }}</AppBadge>
                <span class="text-gray-400" aria-hidden="true">→</span>
                <AppBadge tone="brand">v{{ document.version + 1 }}</AppBadge>
                <span class="sr-only"
                    >The new file becomes version
                    {{ document.version + 1 }}.</span
                >
            </div>

            <FileUploader
                v-model="form.data.file"
                label="New file"
                :accept="DOCUMENT_ACCEPT"
                :max-size-mb="DOCUMENT_MAX_MB"
                :progress="progress"
                :uploading="form.processing"
                :error="form.errors.file"
                required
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
                form="course-document-replace"
                :icon="Replace"
                :loading="form.processing"
                :disabled="form.data.file.length === 0"
                >Replace file</AppButton
            >
        </template>
    </AppModal>
</template>
