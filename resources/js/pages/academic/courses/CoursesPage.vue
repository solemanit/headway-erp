<script setup lang="ts">
import { BookOpen, Plus } from '@lucide/vue';
import { computed, onMounted, shallowRef } from 'vue';
import { COURSE_EXPORT_URL, listCourses } from '@/api/academic';
import CourseThumbnail from '@/components/academic/courses/CourseThumbnail.vue';
import { COURSE_STATUS_OPTIONS } from '@/components/academic/courses/courseStatus';
import { useCourseActions } from '@/components/academic/courses/useCourseActions';
import {
    loadCategoryOptions,
    loadEmployeeOptions,
} from '@/components/academic/optionLoaders';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import DateRangePicker from '@/components/ui/DateRangePicker.vue';
import ExportMenu from '@/components/ui/ExportMenu.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type {
    DropdownItem,
    SelectOptionInput,
    TableColumn,
} from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import { useAuthStore } from '@/stores/auth';
import type { Course } from '@/types/academic';
import type { DateRange } from '@/utils/dateRange';
import { formatDate } from '@/utils/format';

const auth = useAuthStore();
const money = useMoney();
const courseActions = useCourseActions();

const table = useTable<Course>(
    (params, { signal }) => listCourses(params, { signal }),
    {
        defaultSort: 'code',
        defaultFilters: {
            status: null,
            course_category_id: null,
            instructor_id: null,
            is_discount_eligible: null,
            start_date_from: null,
            start_date_to: null,
        },
    },
);

const columns: TableColumn[] = [
    { key: 'code', label: 'Course', sortable: true },
    { key: 'duration', label: 'Duration', hideBelow: 'lg' },
    {
        key: 'regular_fee',
        label: 'Regular fee',
        sortable: true,
        align: 'right',
    },
    { key: 'instructor', label: 'Instructor', hideBelow: 'md' },
    { key: 'status', label: 'Status' },
    {
        key: 'start_date',
        label: 'Start date',
        sortable: true,
        hideBelow: 'sm',
    },
];

/* ---------------- Filters ---------------- */

type FilterInput = string | number | (string | number)[] | null | undefined;

function filterText(key: string): string | null {
    const value = table.params.filter[key];
    return value === null || value === undefined || value === ''
        ? null
        : String(value);
}

function singleFilter(key: string) {
    return computed({
        get: () => filterText(key),
        set: (value: FilterInput) =>
            table.setFilter(
                key,
                Array.isArray(value) || value === null || value === undefined
                    ? null
                    : String(value),
            ),
    });
}

const statusFilter = singleFilter('status');
const categoryFilter = singleFilter('course_category_id');
const instructorFilter = singleFilter('instructor_id');
const discountFilter = singleFilter('is_discount_eligible');

const discountOptions = [
    { value: '1', label: 'Discount eligible' },
    { value: '0', label: 'Not eligible' },
];

const startDateRange = computed({
    get: (): DateRange => ({
        from: filterText('start_date_from'),
        to: filterText('start_date_to'),
    }),
    set: (range: DateRange) =>
        table.setFilters({
            start_date_from: range.from,
            start_date_to: range.to,
        }),
});

/** Employee options need one of these permissions (EmployeePolicy::options). */
const canLoadInstructors = computed(() =>
    auth.can([
        'employees.view',
        'courses.create',
        'courses.edit',
        'batches.create',
        'batches.edit',
        'expenses.create',
        'expenses.edit',
    ]),
);

const categoryOptions = shallowRef<SelectOptionInput[]>([]);
const instructorOptions = shallowRef<SelectOptionInput[]>([]);

/** Keep the filtered value's label even when it is not among the loaded options. */
function withCurrent(
    options: readonly SelectOptionInput[],
    current: string | null,
    label: string | undefined,
): SelectOptionInput[] {
    if (
        current === null ||
        !label ||
        options.some((option) => String(option.value) === current)
    ) {
        return [...options];
    }
    return [...options, { value: current, label }];
}

const categoryFilterOptions = computed(() => {
    const current = categoryFilter.value;
    const category = table.rows.find(
        (row) => String(row.course_category_id) === current,
    )?.category;
    return withCurrent(categoryOptions.value, current, category?.name);
});

const instructorFilterOptions = computed(() => {
    const current = instructorFilter.value;
    const instructor = table.rows.find(
        (row) => String(row.instructor_id) === current,
    )?.instructor;
    return withCurrent(
        instructorOptions.value,
        current,
        instructor ? `${instructor.employee_code} · ${instructor.name}` : undefined,
    );
});

onMounted(() => {
    loadCategoryOptions('')
        .then((options) => {
            categoryOptions.value = options;
        })
        .catch(() => {
            categoryOptions.value = [];
        });
    if (canLoadInstructors.value) {
        loadEmployeeOptions('', true)
            .then((options) => {
                instructorOptions.value = options;
            })
            .catch(() => {
                instructorOptions.value = [];
            });
    }
});

const exportParams = computed(() => ({
    search: table.params.search.trim() || undefined,
    sort: table.params.sort ?? undefined,
    filter: { ...table.params.filter },
}));

/* ---------------- Row actions ---------------- */

function rowActions(course: Course): DropdownItem[] {
    return courseActions.menuItems(course, {
        view: true,
        edit: true,
        onChanged: () => void table.reload(),
        onDeleted: () => void table.reload(),
    });
}
</script>

<template>
    <div>
        <PageHeader
            title="Courses"
            description="The course catalogue: fees, duration, staff and status."
        >
            <template #actions>
                <ExportMenu
                    :url="COURSE_EXPORT_URL"
                    :params="exportParams"
                    permission="courses.export"
                    filename="courses"
                />
                <AppButton
                    v-can="'courses.create'"
                    :icon="Plus"
                    :to="{ name: 'courses.create' }"
                    >New Course</AppButton
                >
            </template>
        </PageHeader>

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search code or name…"
                label="Search courses"
            />
            <FilterDropdown
                v-model="statusFilter"
                label="Status"
                :options="COURSE_STATUS_OPTIONS"
            />
            <FilterDropdown
                v-if="categoryFilterOptions.length > 0"
                v-model="categoryFilter"
                label="Category"
                :options="categoryFilterOptions"
            />
            <FilterDropdown
                v-if="instructorFilterOptions.length > 0"
                v-model="instructorFilter"
                label="Instructor"
                :options="instructorFilterOptions"
            />
            <FilterDropdown
                v-model="discountFilter"
                label="Discount"
                :options="discountOptions"
            />
            <DateRangePicker
                v-model="startDateRange"
                label="Start date"
                placeholder="Any start date"
                hide-label
                class="w-full sm:w-64"
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="BookOpen"
            :empty-title="
                table.hasActiveFilters ? 'No matching courses' : 'No courses yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or clear the filters.'
                    : 'Add the first course to start the catalogue.'
            "
            caption="Courses"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-code="{ row }">
                <div class="flex min-w-0 items-center gap-3">
                    <CourseThumbnail :url="row.thumbnail_url" />
                    <div class="min-w-0">
                        <RouterLink
                            :to="{ name: 'courses.show', params: { id: row.id } }"
                            class="block font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                        >
                            <span
                                class="font-mono text-theme-xs text-gray-500 dark:text-gray-400"
                                >{{ row.code }}</span
                            >
                            <span class="block truncate">{{ row.name }}</span>
                        </RouterLink>
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.category?.name ?? 'Uncategorised' }}
                        </p>
                    </div>
                </div>
            </template>

            <template #cell-duration="{ row }">
                <span class="whitespace-nowrap">{{ row.duration_label }}</span>
            </template>

            <template #cell-regular_fee="{ row }">
                <span class="whitespace-nowrap tabular-nums">{{
                    money.format(row.regular_fee)
                }}</span>
                <p
                    v-if="!row.is_discount_eligible"
                    class="text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    No discounts
                </p>
            </template>

            <template #cell-instructor="{ row }">
                <span v-if="row.instructor">{{ row.instructor.name }}</span>
                <span v-else class="text-gray-400 dark:text-gray-500"
                    >Not assigned</span
                >
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status_label" />
            </template>

            <template #cell-start_date="{ row }">
                <span class="whitespace-nowrap">{{
                    formatDate(row.start_date)
                }}</span>
            </template>

            <template #actions="{ row }">
                <AppDropdown
                    :items="rowActions(row)"
                    :label="`Actions for ${row.code}`"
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
    </div>
</template>
