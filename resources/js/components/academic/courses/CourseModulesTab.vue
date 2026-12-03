<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    Clock,
    FileText,
    GripVertical,
    ListOrdered,
    Pencil,
    Plus,
    Trash,
} from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
import {
    deleteCourseModule,
    listCourseModules,
    reorderCourseModules,
} from '@/api/academic';
import { isApiError } from '@/api/types';
import AppButton from '@/components/ui/AppButton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import type { CourseModule } from '@/types/academic';
import { cn } from '@/utils/cn';
import { formatNumber, pluralize } from '@/utils/format';
import { academicErrorMessage, isAnnouncedGlobally } from '../errors';
import CourseModuleDrawer from './CourseModuleDrawer.vue';
import { useModuleReorder } from './moduleOrder';

/**
 * Ordered syllabus of a course. Modules are added/edited in a drawer and
 * reordered with the up/down buttons (or drag & drop); the new order shows
 * immediately and is rolled back if saving it fails.
 */
const props = defineProps<{
    courseId: number;
    initialModules: readonly CourseModule[];
    canEdit: boolean;
}>();

const emit = defineEmits<{ changed: [] }>();

const toast = useToast();
const { confirm } = useConfirm();

const modules = ref<CourseModule[]>([...props.initialModules]);
const refreshing = ref(false);
const announcement = ref('');

const reorder = useModuleReorder({
    items: modules,
    persist: async (ids) =>
        (await reorderCourseModules(props.courseId, ids)).data,
    onMoved: (module, position, total) => {
        announcement.value = `${module.title} moved to position ${position} of ${total}.`;
    },
    onError: (error) => {
        announcement.value =
            'The new order could not be saved. The previous order was restored.';
        if (!isApiError(error) || !isAnnouncedGlobally(error)) {
            toast.error(
                `The new order could not be saved: ${academicErrorMessage(error)}`,
            );
        }
        // The module list may have changed elsewhere (422 invalid_module_order).
        if (isApiError(error) && error.status === 422) {
            void refresh();
        }
    },
});

const totalHours = computed(() =>
    modules.value.reduce(
        (sum, module) => sum + (Number(module.duration_hours) || 0),
        0,
    ),
);

function hoursLabel(hours: string | number): string {
    const value = Number(hours);
    return `${formatNumber(value, { decimals: Number.isInteger(value) ? 0 : 2 })} ${value === 1 ? 'hour' : 'hours'}`;
}

async function refresh(): Promise<void> {
    refreshing.value = true;
    try {
        modules.value = (await listCourseModules(props.courseId)).data;
    } catch (error: unknown) {
        if (!isApiError(error) || !isAnnouncedGlobally(error)) {
            toast.error(academicErrorMessage(error));
        }
    } finally {
        refreshing.value = false;
    }
}

/* ---------------- Reordering ---------------- */

async function move(index: number, direction: -1 | 1): Promise<void> {
    const module = modules.value[index];
    if (!module) {
        return;
    }
    await reorder.move(index, index + direction);
    // Keep keyboard focus on the moved module's buttons.
    await nextTick();
    const newIndex = modules.value.findIndex((item) => item.id === module.id);
    const preferred = direction < 0 ? 'up' : 'down';
    const fallback = direction < 0 ? 'down' : 'up';
    const atEdge =
        direction < 0 ? newIndex === 0 : newIndex === modules.value.length - 1;
    document
        .getElementById(`module-${module.id}-${atEdge ? fallback : preferred}`)
        ?.focus();
}

const canDrag = computed(
    () => props.canEdit && !reorder.saving && modules.value.length > 1,
);
const dragIndex = ref<number | null>(null);
const dropIndex = ref<number | null>(null);

function onDragStart(event: DragEvent, index: number): void {
    if (!canDrag.value) {
        event.preventDefault();
        return;
    }
    dragIndex.value = index;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData(
            'text/plain',
            String(modules.value[index]?.id ?? ''),
        );
    }
}

function onDragOver(event: DragEvent, index: number): void {
    if (dragIndex.value === null) {
        return;
    }
    event.preventDefault();
    dropIndex.value = index;
    if (event.dataTransfer) {
        event.dataTransfer.dropEffect = 'move';
    }
}

function onDragEnd(): void {
    dragIndex.value = null;
    dropIndex.value = null;
}

function onDrop(event: DragEvent, index: number): void {
    event.preventDefault();
    const from = dragIndex.value;
    onDragEnd();
    if (from !== null && from !== index) {
        void reorder.move(from, index);
    }
}

/* ---------------- Add / edit / delete ---------------- */

const drawer = reactive<{ open: boolean; module: CourseModule | null }>({
    open: false,
    module: null,
});

function openCreate(): void {
    drawer.module = null;
    drawer.open = true;
}

function openEdit(module: CourseModule): void {
    drawer.module = module;
    drawer.open = true;
}

async function onSaved(): Promise<void> {
    await refresh();
    emit('changed');
}

async function remove(module: CourseModule): Promise<void> {
    const documents = module.documents_count ?? 0;
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete module?',
        message: `“${module.title}” will be removed from the syllabus.${
            documents > 0
                ? ` Its ${pluralize(documents, 'document')} stay on the course without a module.`
                : ''
        }`,
        confirmText: 'Delete module',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deleteCourseModule(
                props.courseId,
                module.id,
            );
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Module deleted.');
        await refresh();
        emit('changed');
    }
}
</script>

<template>
    <div>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2
                    class="text-lg font-semibold text-gray-800 dark:text-white/90"
                >
                    Syllabus
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ pluralize(modules.length, 'module') }}
                    <template v-if="totalHours > 0">
                        · {{ hoursLabel(totalHours) }} in total</template
                    >
                    <template v-if="canEdit && modules.length > 1">
                        · use the arrows (or drag) to reorder</template
                    >
                </p>
            </div>
            <AppButton v-if="canEdit" :icon="Plus" @click="openCreate"
                >Add module</AppButton
            >
        </div>

        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <div
            v-if="modules.length === 0"
            class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        >
            <EmptyState
                :icon="ListOrdered"
                title="No modules yet"
                :description="
                    canEdit
                        ? 'Break the course into modules to organise its syllabus and documents.'
                        : 'The syllabus has not been added for this course yet.'
                "
            >
                <AppButton
                    v-if="canEdit"
                    size="sm"
                    :icon="Plus"
                    @click="openCreate"
                    >Add the first module</AppButton
                >
            </EmptyState>
        </div>

        <ol
            v-else
            class="space-y-3"
            :aria-busy="reorder.saving || refreshing ? 'true' : undefined"
            aria-label="Course modules in syllabus order"
        >
            <li
                v-for="(module, index) in modules"
                :key="module.id"
                :draggable="canDrag ? 'true' : 'false'"
                :class="
                    cn(
                        'rounded-2xl border bg-white p-4 transition-colors dark:bg-white/[0.03]',
                        dropIndex === index && dragIndex !== index
                            ? 'border-brand-400 ring-2 ring-brand-500/20 dark:border-brand-700'
                            : 'border-gray-200 dark:border-gray-800',
                        dragIndex === index && 'opacity-60',
                    )
                "
                @dragstart="onDragStart($event, index)"
                @dragover="onDragOver($event, index)"
                @drop="onDrop($event, index)"
                @dragend="onDragEnd"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <GripVertical
                            v-if="canDrag"
                            class="mt-1.5 size-4 shrink-0 cursor-grab text-gray-400 dark:text-gray-500"
                            aria-hidden="true"
                        />
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-semibold text-brand-500 dark:bg-brand-500/15 dark:text-brand-400"
                            :aria-label="`Module ${index + 1}`"
                            >{{ index + 1 }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <h3
                                class="font-medium break-words text-gray-800 dark:text-white/90"
                            >
                                {{ module.title }}
                            </h3>
                            <p
                                class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-theme-xs text-gray-500 dark:text-gray-400"
                            >
                                <span
                                    v-if="module.duration_hours !== null"
                                    class="inline-flex items-center gap-1"
                                >
                                    <Clock class="size-3.5" aria-hidden="true" />
                                    {{ hoursLabel(module.duration_hours) }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <FileText
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {{
                                        pluralize(
                                            module.documents_count ?? 0,
                                            'document',
                                        )
                                    }}
                                </span>
                            </p>
                            <p
                                v-if="module.description"
                                class="mt-2 line-clamp-3 text-sm whitespace-pre-line text-gray-600 dark:text-gray-300"
                            >
                                {{ module.description }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="canEdit"
                        class="flex shrink-0 items-center gap-1 self-end sm:self-start"
                    >
                        <AppButton
                            :id="`module-${module.id}-up`"
                            variant="ghost"
                            size="sm"
                            :icon="ArrowUp"
                            :aria-label="`Move ${module.title} up`"
                            :disabled="index === 0 || reorder.saving"
                            @click="move(index, -1)"
                        />
                        <AppButton
                            :id="`module-${module.id}-down`"
                            variant="ghost"
                            size="sm"
                            :icon="ArrowDown"
                            :aria-label="`Move ${module.title} down`"
                            :disabled="
                                index === modules.length - 1 || reorder.saving
                            "
                            @click="move(index, 1)"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            :icon="Pencil"
                            :aria-label="`Edit ${module.title}`"
                            :disabled="reorder.saving"
                            @click="openEdit(module)"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            :icon="Trash"
                            :aria-label="`Delete ${module.title}`"
                            :disabled="reorder.saving"
                            class="text-error-600 hover:text-error-700 dark:text-error-400"
                            @click="remove(module)"
                        />
                    </div>
                </div>
            </li>
        </ol>

        <CourseModuleDrawer
            v-model:open="drawer.open"
            :course-id="courseId"
            :module="drawer.module"
            :next-position="modules.length + 1"
            @saved="onSaved"
        />
    </div>
</template>
