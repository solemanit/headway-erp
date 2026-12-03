<script setup lang="ts">
import {
    Download,
    Eye,
    File as FileIcon,
    FileArchive,
    FileImage,
    FileSpreadsheet,
    FileText,
    Files,
    Pencil,
    Presentation,
    Replace,
    Trash,
    Upload,
} from '@lucide/vue';
import { computed, reactive, type Component } from 'vue';
import {
    deleteCourseDocument,
    downloadCourseDocument,
    listCourseDocuments,
    previewCourseDocument,
} from '@/api/academic';
import { isApiError } from '@/api/types';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import type { DropdownItem, TableColumn } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import type { Course, CourseDocument } from '@/types/academic';
import { formatDate, formatDateTime } from '@/utils/format';
import { academicErrorMessage, isAnnouncedGlobally } from '../errors';
import DocumentEditDrawer from './DocumentEditDrawer.vue';
import DocumentReplaceModal from './DocumentReplaceModal.vue';
import { moduleOptions, NO_MODULE } from './documentUpload';
import DocumentUploadModal from './DocumentUploadModal.vue';

/**
 * Private course documents: search, filter by module, upload several files,
 * preview (PDF/images), download, edit details, replace the file (new
 * version) and delete. Row actions follow the API's `can` hints (instructors
 * may only manage documents of the courses they teach).
 */
const props = defineProps<{
    course: Pick<Course, 'id' | 'modules' | 'can'>;
}>();

const emit = defineEmits<{ changed: [] }>();

const auth = useAuthStore();
const toast = useToast();
const { confirm } = useConfirm();

const table = useTable<CourseDocument>(
    (params, { signal }) =>
        listCourseDocuments(props.course.id, params, { signal }),
    {
        defaultSort: '-created_at',
        defaultFilters: { course_module_id: null },
        queryPrefix: 'doc_',
    },
);

const columns: TableColumn[] = [
    { key: 'title', label: 'Document', sortable: true },
    { key: 'module', label: 'Module', hideBelow: 'md' },
    {
        key: 'version',
        label: 'Version',
        sortable: true,
        align: 'center',
        width: '96px',
    },
    {
        key: 'size_bytes',
        label: 'Size',
        sortable: true,
        align: 'right',
        hideBelow: 'sm',
        width: '110px',
    },
    {
        key: 'created_at',
        label: 'Uploaded',
        sortable: true,
        hideBelow: 'lg',
    },
];

const modules = computed(() => props.course.modules ?? []);

const moduleFilterOptions = computed(() => [
    ...moduleOptions(modules.value).map((option) => ({
        value: String(option.value),
        label: option.label,
    })),
    { value: NO_MODULE, label: 'No module' },
]);

const moduleFilter = computed({
    get: () => {
        const value = table.params.filter.course_module_id;
        return value === null || value === undefined || value === ''
            ? null
            : String(value);
    },
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setFilter(
            'course_module_id',
            Array.isArray(value) || value === null || value === undefined
                ? null
                : String(value),
        ),
});

const canUpload = computed(
    () =>
        props.course.can?.upload_documents ??
        auth.can('course_documents.create'),
);

/** Module the upload modal starts with: the module the list is filtered by. */
const uploadModuleId = computed(() => {
    const value = moduleFilter.value;
    const id = value === null || value === NO_MODULE ? NaN : Number(value);
    return Number.isInteger(id) && id > 0 ? id : null;
});

const EXTENSION_ICONS: Record<string, Component> = {
    pdf: FileText,
    doc: FileText,
    docx: FileText,
    xls: FileSpreadsheet,
    xlsx: FileSpreadsheet,
    ppt: Presentation,
    pptx: Presentation,
    zip: FileArchive,
};

function iconFor(document: CourseDocument): Component {
    if (document.mime_type.startsWith('image/')) {
        return FileImage;
    }
    return EXTENSION_ICONS[document.extension.toLowerCase()] ?? FileIcon;
}

/* ---------------- Modals ---------------- */

const uploadModal = reactive({ open: false });
const editDrawer = reactive<{ open: boolean; document: CourseDocument | null }>(
    { open: false, document: null },
);
const replaceModal = reactive<{
    open: boolean;
    document: CourseDocument | null;
}>({ open: false, document: null });

function onUploaded(): void {
    void table.reload();
    emit('changed');
}

function onSaved(): void {
    void table.reload();
    emit('changed');
}

function onReplaced(): void {
    void table.reload();
}

/* ---------------- Actions ---------------- */

function reportError(error: unknown): void {
    if (!isApiError(error) || !isAnnouncedGlobally(error)) {
        toast.error(academicErrorMessage(error));
    }
}

async function preview(document: CourseDocument): Promise<void> {
    try {
        await previewCourseDocument(document);
    } catch (error: unknown) {
        reportError(error);
    }
}

async function download(document: CourseDocument): Promise<void> {
    try {
        await downloadCourseDocument(document);
    } catch (error: unknown) {
        reportError(error);
    }
}

async function remove(document: CourseDocument): Promise<void> {
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete document?',
        message: `“${document.title}” (${document.original_name}, version ${document.version}) will be deleted and its file removed from storage.`,
        confirmText: 'Delete document',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deleteCourseDocument(document.id);
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Document deleted.');
        await table.reload();
        emit('changed');
    }
}

function actionsFor(document: CourseDocument): DropdownItem[] {
    const items: DropdownItem[] = [];
    if (document.previewable) {
        items.push({
            label: 'Preview',
            icon: Eye,
            onSelect: () => void preview(document),
        });
    }
    items.push({
        label: 'Download',
        icon: Download,
        onSelect: () => void download(document),
    });
    if (document.can?.edit) {
        items.push({
            label: 'Edit details',
            icon: Pencil,
            separatorBefore: true,
            onSelect: () => {
                editDrawer.document = document;
                editDrawer.open = true;
            },
        });
    }
    if (document.can?.replace) {
        items.push({
            label: 'Replace file',
            icon: Replace,
            separatorBefore: !document.can.edit,
            onSelect: () => {
                replaceModal.document = document;
                replaceModal.open = true;
            },
        });
    }
    if (document.can?.delete) {
        items.push({
            label: 'Delete',
            icon: Trash,
            variant: 'danger',
            separatorBefore: true,
            onSelect: () => void remove(document),
        });
    }

    return items;
}
</script>

<template>
    <div>
        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search title or file name…"
                label="Search documents"
            />
            <FilterDropdown
                v-if="moduleFilterOptions.length > 1"
                v-model="moduleFilter"
                label="Module"
                :options="moduleFilterOptions"
            />
            <template v-if="canUpload" #actions>
                <AppButton :icon="Upload" @click="uploadModal.open = true"
                    >Upload documents</AppButton
                >
            </template>
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="Files"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching documents'
                    : 'No documents yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or module.'
                    : canUpload
                      ? 'Upload outlines, slides, lab manuals and other course material.'
                      : 'Course material will appear here once it is uploaded.'
            "
            caption="Course documents"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-title="{ row }">
                <div class="flex min-w-0 items-start gap-3">
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400"
                        aria-hidden="true"
                    >
                        <component :is="iconFor(row)" class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <button
                            v-if="row.previewable"
                            type="button"
                            class="text-left font-medium break-words text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                            :title="`Preview ${row.title}`"
                            @click="preview(row)"
                        >
                            {{ row.title }}
                        </button>
                        <p
                            v-else
                            class="font-medium break-words text-gray-800 dark:text-white/90"
                        >
                            {{ row.title }}
                        </p>
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.original_name }}
                            <span class="sm:hidden">· {{ row.size_label }}</span>
                        </p>
                        <p
                            v-if="row.description"
                            class="mt-0.5 line-clamp-2 text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.description }}
                        </p>
                    </div>
                </div>
            </template>

            <template #cell-module="{ row }">
                <span v-if="row.module">{{ row.module.title }}</span>
                <span v-else class="text-gray-400 dark:text-gray-500"
                    >No module</span
                >
            </template>

            <template #cell-version="{ row }">
                <AppBadge
                    :tone="row.version > 1 ? 'brand' : 'gray'"
                    :title="`Version ${row.version}`"
                    >v{{ row.version }}</AppBadge
                >
            </template>

            <template #cell-size_bytes="{ row }">
                <span class="whitespace-nowrap tabular-nums">{{
                    row.size_label
                }}</span>
            </template>

            <template #cell-created_at="{ row }">
                <div class="whitespace-nowrap">
                    <p :title="formatDateTime(row.created_at)">
                        {{ formatDate(row.created_at) }}
                    </p>
                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                        {{ row.uploader?.name ?? 'Unknown user' }}
                    </p>
                </div>
            </template>

            <template #actions="{ row }">
                <AppDropdown
                    :items="actionsFor(row)"
                    :label="`Actions for ${row.title}`"
                    align="end"
                />
            </template>

            <template #footer>
                <AppPagination
                    :meta="table.meta"
                    :disabled="table.loading"
                    @page-change="table.setPage"
                    @per-page-change="table.setPerPage"
                />
            </template>
        </DataTable>

        <DocumentUploadModal
            v-model:open="uploadModal.open"
            :course-id="course.id"
            :modules="modules"
            :default-module-id="uploadModuleId"
            @uploaded="onUploaded"
        />
        <DocumentEditDrawer
            v-model:open="editDrawer.open"
            :document="editDrawer.document"
            :modules="modules"
            @saved="onSaved"
        />
        <DocumentReplaceModal
            v-model:open="replaceModal.open"
            :document="replaceModal.document"
            @replaced="onReplaced"
        />
    </div>
</template>
