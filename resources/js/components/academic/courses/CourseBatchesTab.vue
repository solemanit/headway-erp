<script setup lang="ts">
import { ArrowRight, Layers, Plus } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { listCourseBatches } from '@/api/academic';
import AppButton from '@/components/ui/AppButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { TableColumn } from '@/components/ui/types';
import type { CourseBatchSummary } from '@/types/academic';
import { formatDate, pluralize } from '@/utils/format';
import { academicErrorMessage } from '../errors';

/**
 * The course's most recent batches (GET /batches?filter[course_id]=) with
 * links to the full batch list and to create a batch for this course.
 */
const props = defineProps<{ courseId: number }>();

const LIMIT = 10;

const rows = shallowRef<CourseBatchSummary[]>([]);
const total = ref(0);
const loading = ref(false);
const loadError = ref<string | null>(null);
let controller: AbortController | null = null;

async function load(): Promise<void> {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true;
    loadError.value = null;
    try {
        const response = await listCourseBatches(
            props.courseId,
            { per_page: LIMIT },
            { signal: current.signal },
        );
        if (!current.signal.aborted) {
            rows.value = response.data;
            total.value = response.meta.total;
        }
    } catch (error: unknown) {
        if (!current.signal.aborted) {
            loadError.value = academicErrorMessage(
                error,
                'The batches could not be loaded.',
            );
        }
    } finally {
        if (controller === current) {
            loading.value = false;
            controller = null;
        }
    }
}

watch(
    () => props.courseId,
    () => {
        void load();
    },
    { immediate: true },
);

onBeforeUnmount(() => controller?.abort());

const columns: TableColumn[] = [
    { key: 'name', label: 'Batch' },
    { key: 'schedule', label: 'Schedule', hideBelow: 'md' },
    { key: 'instructor', label: 'Instructor', hideBelow: 'lg' },
    { key: 'seats', label: 'Seats', align: 'right', hideBelow: 'sm' },
    { key: 'status', label: 'Status' },
];

const allBatchesLink = computed<RouteLocationRaw>(() => ({
    path: '/batches',
    query: { course_id: String(props.courseId) },
}));
const newBatchLink = computed<RouteLocationRaw>(() => ({
    path: '/batches/create',
    query: { course_id: String(props.courseId) },
}));

function seats(batch: CourseBatchSummary): string {
    const taken = batch.active_enrollments_count ?? 0;
    return batch.capacity ? `${taken}/${batch.capacity}` : String(taken);
}

function schedule(batch: CourseBatchSummary): string {
    if (batch.start_date && batch.end_date) {
        return `${formatDate(batch.start_date)} – ${formatDate(batch.end_date)}`;
    }
    return batch.start_date ? `From ${formatDate(batch.start_date)}` : '—';
}
</script>

<template>
    <div>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2
                    class="text-lg font-semibold text-gray-800 dark:text-white/90"
                >
                    Batches
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{
                        total > rows.length
                            ? `Showing the latest ${rows.length} of ${pluralize(total, 'batch', 'batches')}.`
                            : 'Class groups that run this course.'
                    }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <AppButton
                    variant="outline"
                    :icon-right="ArrowRight"
                    :to="allBatchesLink"
                    >View all batches</AppButton
                >
                <AppButton
                    v-can="'batches.create'"
                    :icon="Plus"
                    :to="newBatchLink"
                    >New batch</AppButton
                >
            </div>
        </div>

        <DataTable
            :columns="columns"
            :rows="rows"
            :loading="loading"
            :error="loadError"
            :skeleton-rows="3"
            :empty-icon="Layers"
            empty-title="No batches yet"
            empty-description="Create a batch to schedule classes and assign enrolled students."
            caption="Batches of this course"
            @retry="load"
        >
            <template #cell-name="{ row }">
                <RouterLink
                    :to="`/batches/${row.id}`"
                    class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                    >{{ row.name }}</RouterLink
                >
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    {{ row.code }}
                </p>
            </template>
            <template #cell-schedule="{ row }">
                <span class="whitespace-nowrap">{{ schedule(row) }}</span>
            </template>
            <template #cell-instructor="{ row }">
                {{ row.instructor?.name ?? '—' }}
            </template>
            <template #cell-seats="{ row }">
                <span class="tabular-nums">{{ seats(row) }}</span>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status_label" />
            </template>
        </DataTable>
    </div>
</template>
