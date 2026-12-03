<script setup lang="ts">
import { Eye, GraduationCap, Pencil, Trash, UserPlus } from '@lucide/vue';
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import {
    COURSE_OPTION_PERMISSIONS,
    STUDENT_EXPORT_URL,
    deleteStudent,
    listStudents,
} from '@/api/students';
import StudentCourseFilter from '@/components/students/StudentCourseFilter.vue';
import {
    GENDER_OPTIONS,
    HAS_DUE_OPTIONS,
    STUDENT_STATUS_OPTIONS,
    isPositiveAmount,
} from '@/components/students/studentOptions';
import AppAvatar from '@/components/ui/AppAvatar.vue';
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
import type { DropdownItem, TableColumn } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import type { StudentListItem } from '@/types/students';
import type { DateRange } from '@/utils/dateRange';
import { formatDate, formatNumber } from '@/utils/format';

const auth = useAuthStore();
const money = useMoney();
const toast = useToast();
const { confirm } = useConfirm();

const table = useTable<StudentListItem>(
    (params, { signal }) => listStudents(params, { signal }),
    {
        defaultSort: '-created_at',
        defaultFilters: {
            status: null,
            gender: null,
            has_due: null,
            course_id: null,
            registration_from: null,
            registration_to: null,
        },
    },
);

const columns: TableColumn[] = [
    { key: 'student_code', label: 'Student ID', sortable: true },
    { key: 'name', label: 'Student', sortable: true },
    { key: 'gender', label: 'Gender', hideBelow: 'lg' },
    {
        key: 'registration_date',
        label: 'Registered',
        sortable: true,
        hideBelow: 'md',
    },
    {
        key: 'enrollments',
        label: 'Enrollments',
        align: 'center',
        hideBelow: 'xl',
    },
    { key: 'total_due', label: 'Total due', align: 'right', hideBelow: 'sm' },
    { key: 'status', label: 'Status' },
];

/* ---------------- Filters ---------------- */

type FilterModel = string | number | (string | number)[] | null | undefined;

function filterText(key: string): string | null {
    const value = table.params.filter[key];
    if (value === null || value === undefined || value === '') {
        return null;
    }
    return Array.isArray(value) ? value.join(',') : String(value);
}

function filterModel(key: string) {
    return computed<FilterModel>({
        get: () => {
            const value = table.params.filter[key];
            return typeof value === 'boolean' ? (value ? '1' : '0') : value;
        },
        set: (value) =>
            table.setFilter(
                key,
                Array.isArray(value) && value.length === 0
                    ? null
                    : (value ?? null),
            ),
    });
}

const statusFilter = filterModel('status');
const genderFilter = filterModel('gender');
const dueFilter = filterModel('has_due');

const courseFilter = computed<string | number | null>({
    get: () => {
        const value = filterText('course_id');
        if (value === null) {
            return null;
        }
        const id = Number(value);
        return Number.isInteger(id) && id > 0 ? id : value;
    },
    set: (value) => table.setFilter('course_id', value ?? null),
});

const canFilterByCourse = computed(() => auth.can(COURSE_OPTION_PERMISSIONS));

const registrationRange = computed<DateRange>({
    get: () => ({
        from: filterText('registration_from'),
        to: filterText('registration_to'),
    }),
    set: (range) =>
        table.setFilters({
            registration_from: range.from ?? null,
            registration_to: range.to ?? null,
        }),
});

/** Same search, filters and sort as the list (ExportMenu drops page/per_page). */
const exportParams = computed(() => ({
    search: table.params.search.trim(),
    filter: { ...table.params.filter },
    sort: table.params.sort,
}));

/* ---------------- Row actions ---------------- */

function enrollLink(student: StudentListItem) {
    return {
        path: '/enrollments/create',
        query: { student_id: String(student.id) },
    };
}

async function remove(student: StudentListItem): Promise<void> {
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete student?',
        message: `${student.name} (${student.student_code}) will be removed from the student register. Students with enrollments cannot be deleted — mark them inactive instead.`,
        confirmText: 'Delete student',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deleteStudent(student.id);
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Student deleted.');
        await table.reload();
    }
}

function actionsFor(student: StudentListItem): DropdownItem[] {
    const items: DropdownItem[] = [
        {
            label: 'View profile',
            icon: Eye,
            to: { name: 'students.show', params: { id: student.id } },
        },
    ];
    if (student.can.edit) {
        items.push({
            label: 'Edit',
            icon: Pencil,
            permission: 'students.edit',
            to: { name: 'students.edit', params: { id: student.id } },
        });
    }
    if (student.can.enroll) {
        items.push({
            label: 'Enroll in course',
            icon: GraduationCap,
            permission: 'enrollments.create',
            to: enrollLink(student),
        });
    }
    if (student.can.delete) {
        items.push({
            label: 'Delete',
            icon: Trash,
            variant: 'danger',
            permission: 'students.delete',
            separatorBefore: true,
            onSelect: () => void remove(student),
        });
    }
    return items;
}
</script>

<template>
    <div>
        <PageHeader
            title="Students"
            description="Registered students, their enrollments and outstanding dues."
        >
            <template #actions>
                <ExportMenu
                    :url="STUDENT_EXPORT_URL"
                    :params="exportParams"
                    permission="students.export"
                    filename="students"
                />
                <AppButton
                    v-can="'students.create'"
                    :icon="UserPlus"
                    :to="{ name: 'students.create' }"
                    >Register Student</AppButton
                >
            </template>
        </PageHeader>

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search ID, name, phone or email…"
                label="Search students"
                class="sm:w-64"
            />
            <FilterDropdown
                v-model="statusFilter"
                label="Status"
                :options="STUDENT_STATUS_OPTIONS"
                multiple
            />
            <FilterDropdown
                v-model="genderFilter"
                label="Gender"
                :options="GENDER_OPTIONS"
            />
            <FilterDropdown
                v-model="dueFilter"
                label="Dues"
                :options="HAS_DUE_OPTIONS"
            />
            <StudentCourseFilter
                v-if="canFilterByCourse"
                v-model="courseFilter"
                class="w-full sm:w-56"
            />
            <DateRangePicker
                v-model="registrationRange"
                label="Registration date"
                placeholder="Registered any time"
                hide-label
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="GraduationCap"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching students'
                    : 'No students registered yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or clear the filters.'
                    : 'Register the first student to get started.'
            "
            caption="Students"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-student_code="{ row }">
                <RouterLink
                    :to="{ name: 'students.show', params: { id: row.id } }"
                    class="font-mono text-theme-sm whitespace-nowrap text-gray-700 hover:text-brand-500 dark:text-gray-300 dark:hover:text-brand-400"
                    >{{ row.student_code }}</RouterLink
                >
            </template>

            <template #cell-name="{ row }">
                <div class="flex min-w-0 items-center gap-3">
                    <AppAvatar
                        :src="row.photo_url"
                        :name="row.name"
                        size="md"
                        decorative
                    />
                    <div class="min-w-0">
                        <RouterLink
                            :to="{
                                name: 'students.show',
                                params: { id: row.id },
                            }"
                            class="block truncate font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                            >{{ row.name }}</RouterLink
                        >
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.phone }}
                            <span v-if="row.email" class="hidden lg:inline">
                                · {{ row.email }}</span
                            >
                        </p>
                    </div>
                </div>
            </template>

            <template #cell-gender="{ row }">
                {{ row.gender_label }}
            </template>

            <template #cell-registration_date="{ row }">
                <span class="whitespace-nowrap">{{
                    formatDate(row.registration_date)
                }}</span>
            </template>

            <template #cell-enrollments="{ row }">
                <span
                    class="whitespace-nowrap"
                    :title="`${row.active_enrollments_count} active of ${row.enrollments_count} total`"
                >
                    <span class="font-medium text-gray-800 dark:text-white/90">
                        {{ formatNumber(row.active_enrollments_count) }}
                    </span>
                    <span class="text-gray-400 dark:text-gray-500">
                        / {{ formatNumber(row.enrollments_count) }}</span
                    >
                    <span class="sr-only"> active of total enrollments</span>
                </span>
            </template>

            <template #cell-total_due="{ row }">
                <span
                    :class="[
                        'font-medium whitespace-nowrap',
                        isPositiveAmount(row.total_due)
                            ? 'text-error-600 dark:text-error-400'
                            : 'text-gray-500 dark:text-gray-400',
                    ]"
                    >{{ money.format(row.total_due) }}</span
                >
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status_label" />
            </template>

            <template #actions="{ row }">
                <AppDropdown
                    :items="actionsFor(row)"
                    :label="`Actions for ${row.name}`"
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
