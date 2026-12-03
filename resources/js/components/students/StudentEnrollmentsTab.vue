<script setup lang="ts">
import { CalendarCheck, Plus } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import { listStudentEnrollments } from '@/api/students';
import AppButton from '@/components/ui/AppButton.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { TableColumn } from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import type { StudentEnrollment } from '@/types/students';
import { formatDate } from '@/utils/format';
import { isPositiveAmount } from './studentOptions';

/** Enrollment history (GET /students/{id}/enrollments, newest first). */
const props = withDefaults(
    defineProps<{ studentId: number; canEnroll?: boolean }>(),
    { canEnroll: false },
);

const money = useMoney();

const table = useTable<StudentEnrollment>(
    (params, { signal }) =>
        listStudentEnrollments(props.studentId, params, { signal }),
    { queryPrefix: 'enr_', defaultPerPage: 10 },
);

const columns: TableColumn[] = [
    { key: 'enrollment_no', label: 'Enrollment' },
    { key: 'course', label: 'Course' },
    { key: 'batch', label: 'Batch', hideBelow: 'lg' },
    { key: 'final_fee', label: 'Fee', align: 'right', hideBelow: 'md' },
    { key: 'balance_due', label: 'Due', align: 'right' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="table.rows"
        :loading="table.loading"
        :error="table.error?.message"
        :empty-icon="CalendarCheck"
        empty-title="No enrollments yet"
        empty-description="Courses this student enrolls in will be listed here."
        caption="Enrollments"
        @retry="table.reload()"
    >
        <template #empty>
            <div
                class="flex flex-col items-center gap-3 px-6 py-10 text-center"
            >
                <CalendarCheck
                    class="size-8 text-gray-400 dark:text-gray-500"
                    aria-hidden="true"
                />
                <div>
                    <p
                        class="text-sm font-medium text-gray-800 dark:text-white/90"
                    >
                        No enrollments yet
                    </p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Courses this student enrolls in will be listed here.
                    </p>
                </div>
                <AppButton
                    v-if="canEnroll"
                    size="sm"
                    :icon="Plus"
                    :to="{
                        path: '/enrollments/create',
                        query: { student_id: String(studentId) },
                    }"
                    >Enroll in a course</AppButton
                >
            </div>
        </template>

        <template #cell-enrollment_no="{ row }">
            <RouterLink
                :to="`/enrollments/${row.id}`"
                class="font-medium whitespace-nowrap text-brand-500 hover:text-brand-600 dark:text-brand-400"
                >{{ row.enrollment_no }}</RouterLink
            >
            <p
                class="text-theme-xs whitespace-nowrap text-gray-500 dark:text-gray-400"
            >
                {{ formatDate(row.enrollment_date) }}
            </p>
        </template>

        <template #cell-course="{ row }">
            <template v-if="row.course">
                <p class="font-medium text-gray-800 dark:text-white/90">
                    {{ row.course.name }}
                </p>
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    {{ row.course.code }} · {{ row.payment_plan_label }}
                </p>
            </template>
            <span v-else class="text-gray-400">—</span>
        </template>

        <template #cell-batch="{ row }">
            <span v-if="row.batch" class="whitespace-nowrap">{{
                row.batch.code
            }}</span>
            <span v-else class="text-gray-400 dark:text-gray-500"
                >Not assigned</span
            >
        </template>

        <template #cell-final_fee="{ row }">
            <span class="whitespace-nowrap">{{
                money.format(row.final_fee)
            }}</span>
            <p
                v-if="isPositiveAmount(row.discount_amount)"
                class="text-theme-xs whitespace-nowrap text-gray-500 dark:text-gray-400"
            >
                − {{ money.format(row.discount_amount) }} discount
            </p>
        </template>

        <template #cell-balance_due="{ row }">
            <template v-if="row.invoice">
                <RouterLink
                    v-if="$can('invoices.view')"
                    :to="`/invoices/${row.invoice.id}`"
                    :class="[
                        'font-medium whitespace-nowrap hover:underline',
                        isPositiveAmount(row.invoice.balance_due)
                            ? 'text-error-600 dark:text-error-400'
                            : 'text-gray-700 dark:text-gray-300',
                    ]"
                    >{{ money.format(row.invoice.balance_due) }}</RouterLink
                >
                <span
                    v-else
                    :class="[
                        'font-medium whitespace-nowrap',
                        isPositiveAmount(row.invoice.balance_due)
                            ? 'text-error-600 dark:text-error-400'
                            : 'text-gray-700 dark:text-gray-300',
                    ]"
                    >{{ money.format(row.invoice.balance_due) }}</span
                >
            </template>
            <span
                v-else
                class="text-theme-xs whitespace-nowrap text-gray-400 dark:text-gray-500"
                >No invoice</span
            >
        </template>

        <template #cell-status="{ row }">
            <StatusBadge :status="row.status" :label="row.status_label" />
        </template>

        <template #footer>
            <AppPagination
                :meta="table.meta"
                :disabled="table.loading"
                :per-page-options="[10, 25, 50]"
                @page-change="table.setPage"
                @per-page-change="table.setPerPage"
            />
        </template>
    </DataTable>
</template>
