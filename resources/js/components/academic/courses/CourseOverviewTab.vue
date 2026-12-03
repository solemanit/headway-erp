<script setup lang="ts">
import {
    Banknote,
    Layers,
    Receipt,
    RotateCcw,
    UserCheck,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { getCourseStatistics } from '@/api/academic';
import BarChart from '@/components/charts/BarChart.vue';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import DescriptionList from '@/components/ui/DescriptionList.vue';
import StatisticsCard from '@/components/ui/StatisticsCard.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { DescriptionItem } from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import { useAuthStore } from '@/stores/auth';
import type { Course, CourseStatistics, EmployeeSummary } from '@/types/academic';
import { formatDate, formatDateTime, formatNumber } from '@/utils/format';
import { academicErrorMessage } from '../errors';

/**
 * Course overview: enrollment, revenue and batch statistics, the monthly
 * enrollment chart and the course details.
 */
const props = defineProps<{ course: Course }>();

const auth = useAuthStore();
const money = useMoney();

const stats = shallowRef<CourseStatistics | null>(null);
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
        const response = await getCourseStatistics(props.course.id, {
            signal: current.signal,
        });
        if (!current.signal.aborted) {
            stats.value = response.data;
        }
    } catch (error: unknown) {
        if (!current.signal.aborted) {
            loadError.value = academicErrorMessage(
                error,
                'The statistics could not be loaded.',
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
    () => props.course.id,
    () => {
        void load();
    },
    { immediate: true },
);

onBeforeUnmount(() => controller?.abort());

defineExpose({ reload: load });

/** Revenue cards: for users who can see invoices, or whenever the API sends the figures. */
const showRevenue = computed(
    () => auth.can('invoices.view') || stats.value?.revenue !== undefined,
);

const batchesLink = computed<RouteLocationRaw | undefined>(() =>
    auth.can('batches.view')
        ? { path: '/batches', query: { course_id: String(props.course.id) } }
        : undefined,
);

const chartSeries = computed(() => [
    {
        name: 'Enrollments',
        data: (stats.value?.monthly_enrollments ?? []).map(
            (month) => month.count,
        ),
    },
]);
const chartCategories = computed(() =>
    (stats.value?.monthly_enrollments ?? []).map((month) => month.label),
);

const enrollmentBreakdown = computed(() =>
    (stats.value?.enrollments.by_status ?? []).filter((row) => row.count > 0),
);

function countFormatter(value: number): string {
    return formatNumber(value);
}

function employeeLabel(employee: EmployeeSummary | null | undefined): string {
    return employee ? `${employee.name} (${employee.employee_code})` : '—';
}

const details = computed<DescriptionItem[]>(() => {
    const course = props.course;
    const items: DescriptionItem[] = [
        { label: 'Code', value: course.code },
        { label: 'Name', value: course.name },
        { key: 'category', label: 'Category' },
        { key: 'status', label: 'Status' },
        { label: 'Duration', value: course.duration_label },
        { label: 'Regular fee', value: money.format(course.regular_fee) },
        {
            label: 'Discount eligible',
            value: course.is_discount_eligible
                ? 'Yes — promotion codes and discounts apply'
                : 'No — promotion codes are refused',
        },
        { label: 'Start date', value: formatDate(course.start_date) },
        { label: 'End date', value: formatDate(course.end_date) },
        { key: 'instructor', label: 'Instructor' },
        { key: 'coordinator', label: 'Coordinator' },
        {
            label: 'Modules',
            value: formatNumber(course.modules_count ?? course.modules?.length),
        },
        {
            label: 'Documents',
            value: formatNumber(course.documents_count),
        },
        { label: 'Created', value: formatDateTime(course.created_at) },
        { label: 'Last updated', value: formatDateTime(course.updated_at) },
    ];
    if (course.archived_at) {
        items.push({
            label: 'Archived',
            value: formatDateTime(course.archived_at),
        });
    }
    items.push({ key: 'description', label: 'Description', span: 'full' });

    return items;
});
</script>

<template>
    <div class="space-y-6">
        <AppAlert
            v-if="loadError"
            variant="error"
            title="Statistics unavailable"
        >
            {{ loadError }}
            <template #actions>
                <AppButton
                    size="sm"
                    variant="outline"
                    :icon="RotateCcw"
                    @click="load"
                    >Retry</AppButton
                >
            </template>
        </AppAlert>

        <div
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
            :aria-busy="loading ? 'true' : undefined"
        >
            <StatisticsCard
                title="Enrollments"
                :value="stats?.enrollments.total"
                :icon="Users"
                :loading="loading && !stats"
                description="All enrollments except rejected ones"
            />
            <StatisticsCard
                title="Active enrollments"
                :value="stats?.enrollments.active"
                :icon="UserCheck"
                tone="success"
                :loading="loading && !stats"
            />
            <template v-if="showRevenue">
                <StatisticsCard
                    title="Revenue"
                    :value="
                        stats?.revenue ? money.format(stats.revenue.total) : null
                    "
                    :icon="Receipt"
                    :loading="loading && !stats"
                    description="Invoiced, excluding cancelled invoices"
                />
                <StatisticsCard
                    title="Collected"
                    :value="
                        stats?.revenue
                            ? money.format(stats.revenue.collected)
                            : null
                    "
                    :icon="Banknote"
                    tone="success"
                    :loading="loading && !stats"
                />
                <StatisticsCard
                    title="Outstanding"
                    :value="
                        stats?.revenue
                            ? money.format(stats.revenue.outstanding)
                            : null
                    "
                    :icon="Wallet"
                    tone="warning"
                    :loading="loading && !stats"
                />
            </template>
            <StatisticsCard
                title="Batches"
                :value="stats?.batches.total"
                :icon="Layers"
                tone="info"
                :to="batchesLink"
                :loading="loading && !stats"
            />
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <AppCard
                title="Monthly enrollments"
                description="Last 12 months, excluding rejected enrollments."
                class="xl:col-span-2"
            >
                <BarChart
                    :series="chartSeries"
                    :categories="chartCategories"
                    :loading="loading && !stats"
                    :height="280"
                    :value-formatter="countFormatter"
                />
            </AppCard>
            <AppCard title="Enrollments by status">
                <ul
                    v-if="enrollmentBreakdown.length > 0"
                    class="divide-y divide-gray-100 dark:divide-gray-800"
                >
                    <li
                        v-for="row in enrollmentBreakdown"
                        :key="row.status"
                        class="flex items-center justify-between py-2.5"
                    >
                        <StatusBadge :status="row.status" :label="row.label" />
                        <span
                            class="font-medium text-gray-800 tabular-nums dark:text-white/90"
                            >{{ formatNumber(row.count) }}</span
                        >
                    </li>
                </ul>
                <p
                    v-else
                    class="py-6 text-center text-sm text-gray-500 dark:text-gray-400"
                >
                    {{
                        loading && !stats
                            ? 'Loading…'
                            : 'No enrollments for this course yet.'
                    }}
                </p>
            </AppCard>
        </div>

        <AppCard title="Course details">
            <DescriptionList :items="details" :columns="3">
                <template #item-category>
                    <RouterLink
                        v-if="course.category && $can('course_categories.view')"
                        :to="{
                            name: 'courses.index',
                            query: {
                                'filter[course_category_id]': String(
                                    course.category.id,
                                ),
                            },
                        }"
                        class="text-brand-500 hover:text-brand-600 dark:text-brand-400"
                        >{{ course.category.name }}</RouterLink
                    >
                    <span v-else>{{ course.category?.name ?? '—' }}</span>
                </template>
                <template #item-status>
                    <StatusBadge
                        :status="course.status"
                        :label="course.status_label"
                    />
                </template>
                <template #item-instructor>
                    <RouterLink
                        v-if="course.instructor && $can('employees.view')"
                        :to="`/hr/employees/${course.instructor.id}`"
                        class="text-brand-500 hover:text-brand-600 dark:text-brand-400"
                        >{{ employeeLabel(course.instructor) }}</RouterLink
                    >
                    <span v-else>{{ employeeLabel(course.instructor) }}</span>
                </template>
                <template #item-coordinator>
                    <RouterLink
                        v-if="course.coordinator && $can('employees.view')"
                        :to="`/hr/employees/${course.coordinator.id}`"
                        class="text-brand-500 hover:text-brand-600 dark:text-brand-400"
                        >{{ employeeLabel(course.coordinator) }}</RouterLink
                    >
                    <span v-else>{{ employeeLabel(course.coordinator) }}</span>
                </template>
                <template #item-description>
                    <p
                        v-if="course.description"
                        class="whitespace-pre-line"
                    >
                        {{ course.description }}
                    </p>
                    <span v-else>—</span>
                </template>
            </DescriptionList>
        </AppCard>
    </div>
</template>
