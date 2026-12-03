<script setup lang="ts">
import { FileText } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import { listStudentInvoices } from '@/api/students';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { TableColumn } from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import type { StudentInvoice } from '@/types/students';
import { formatDate } from '@/utils/format';
import { isPositiveAmount } from './studentOptions';

/** Invoice history (GET /students/{id}/invoices, newest first). */
const props = defineProps<{ studentId: number }>();

const money = useMoney();

const table = useTable<StudentInvoice>(
    (params, { signal }) =>
        listStudentInvoices(props.studentId, params, { signal }),
    { queryPrefix: 'inv_', defaultPerPage: 10 },
);

const columns: TableColumn[] = [
    { key: 'invoice_no', label: 'Invoice' },
    { key: 'course', label: 'Course', hideBelow: 'md' },
    { key: 'due_date', label: 'Due date', hideBelow: 'sm' },
    { key: 'total_amount', label: 'Total', align: 'right', hideBelow: 'lg' },
    { key: 'paid_amount', label: 'Paid', align: 'right', hideBelow: 'lg' },
    { key: 'balance_due', label: 'Balance', align: 'right' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="table.rows"
        :loading="table.loading"
        :error="table.error?.message"
        :empty-icon="FileText"
        empty-title="No invoices yet"
        empty-description="An invoice is issued for each approved enrollment."
        caption="Invoices"
        @retry="table.reload()"
    >
        <template #cell-invoice_no="{ row }">
            <div class="flex flex-wrap items-center gap-2">
                <RouterLink
                    :to="`/invoices/${row.id}`"
                    class="font-medium whitespace-nowrap text-brand-500 hover:text-brand-600 dark:text-brand-400"
                    >{{ row.invoice_no }}</RouterLink
                >
                <AppBadge v-if="row.is_overdue" tone="error" dot
                    >Overdue</AppBadge
                >
            </div>
            <p
                class="text-theme-xs whitespace-nowrap text-gray-500 dark:text-gray-400"
            >
                {{ formatDate(row.invoice_date) }}
                <template v-if="row.enrollment">
                    · {{ row.enrollment.enrollment_no }}</template
                >
            </p>
        </template>

        <template #cell-course="{ row }">
            <template v-if="row.course">
                <p class="text-gray-800 dark:text-white/90">
                    {{ row.course.name }}
                </p>
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    {{ row.course.code }}
                </p>
            </template>
            <span v-else class="text-gray-400">—</span>
        </template>

        <template #cell-due_date="{ row }">
            <span
                :class="[
                    'whitespace-nowrap',
                    row.is_overdue &&
                        'font-medium text-error-600 dark:text-error-400',
                ]"
                >{{ formatDate(row.due_date) }}</span
            >
        </template>

        <template #cell-total_amount="{ row }">
            <span class="whitespace-nowrap">{{
                money.format(row.total_amount)
            }}</span>
        </template>

        <template #cell-paid_amount="{ row }">
            <span class="whitespace-nowrap">{{
                money.format(row.paid_amount)
            }}</span>
        </template>

        <template #cell-balance_due="{ row }">
            <span
                :class="[
                    'font-medium whitespace-nowrap',
                    row.status !== 'cancelled' &&
                    isPositiveAmount(row.balance_due)
                        ? 'text-error-600 dark:text-error-400'
                        : 'text-gray-700 dark:text-gray-300',
                ]"
                >{{ money.format(row.balance_due) }}</span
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
