<script setup lang="ts">
import { ReceiptText } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import { listStudentPayments } from '@/api/students';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { TableColumn } from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import type { StudentPayment } from '@/types/students';
import { formatDate, formatDateTime } from '@/utils/format';

/** Payment history (GET /students/{id}/payments): completed and voided. */
const props = defineProps<{ studentId: number }>();

const money = useMoney();

const table = useTable<StudentPayment>(
    (params, { signal }) =>
        listStudentPayments(props.studentId, params, { signal }),
    { queryPrefix: 'pay_', defaultPerPage: 10 },
);

const columns: TableColumn[] = [
    { key: 'receipt_no', label: 'Receipt' },
    { key: 'invoice', label: 'Invoice / course', hideBelow: 'md' },
    { key: 'payment_method', label: 'Method', hideBelow: 'sm' },
    { key: 'amount', label: 'Amount', align: 'right' },
    { key: 'status', label: 'Status' },
];

function isVoided(payment: StudentPayment): boolean {
    return payment.status === 'voided';
}

function voidTitle(payment: StudentPayment): string | undefined {
    if (!isVoided(payment)) {
        return undefined;
    }
    const parts = [`Voided ${formatDateTime(payment.voided_at)}`];
    if (payment.void_reason) {
        parts.push(payment.void_reason);
    }
    return parts.join(' — ');
}
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="table.rows"
        :loading="table.loading"
        :error="table.error?.message"
        :empty-icon="ReceiptText"
        empty-title="No payments yet"
        empty-description="Payments received from this student will be listed here."
        caption="Payments"
        @retry="table.reload()"
    >
        <template #cell-receipt_no="{ row }">
            <RouterLink
                :to="`/payments/${row.id}`"
                :class="[
                    'font-medium whitespace-nowrap hover:text-brand-600',
                    isVoided(row)
                        ? 'text-gray-400 line-through dark:text-gray-500'
                        : 'text-brand-500 dark:text-brand-400',
                ]"
                >{{ row.receipt_no }}</RouterLink
            >
            <p
                class="text-theme-xs whitespace-nowrap text-gray-500 dark:text-gray-400"
            >
                {{ formatDate(row.payment_date) }} ·
                <span class="font-mono">{{ row.transaction_ref }}</span>
            </p>
        </template>

        <template #cell-invoice="{ row }">
            <div :class="isVoided(row) && 'opacity-60'">
                <RouterLink
                    v-if="row.invoice"
                    :to="`/invoices/${row.invoice.id}`"
                    class="whitespace-nowrap text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                    >{{ row.invoice.invoice_no }}</RouterLink
                >
                <span v-else class="text-gray-400">—</span>
                <p
                    v-if="row.course"
                    class="text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    {{ row.course.code }} · {{ row.course.name }}
                </p>
            </div>
        </template>

        <template #cell-payment_method="{ row }">
            <div :class="isVoided(row) && 'opacity-60'">
                <span class="whitespace-nowrap">{{
                    row.payment_method_label
                }}</span>
                <p
                    v-if="row.method_reference"
                    class="text-theme-xs break-all text-gray-500 dark:text-gray-400"
                >
                    {{ row.method_reference }}
                </p>
            </div>
        </template>

        <template #cell-amount="{ row }">
            <span
                :class="[
                    'font-medium whitespace-nowrap',
                    isVoided(row)
                        ? 'text-gray-400 line-through dark:text-gray-500'
                        : 'text-gray-800 dark:text-white/90',
                ]"
                >{{ money.format(row.amount) }}</span
            >
            <span v-if="isVoided(row)" class="sr-only"> (voided)</span>
        </template>

        <template #cell-status="{ row }">
            <span :title="voidTitle(row)">
                <StatusBadge :status="row.status" :label="row.status_label" />
            </span>
            <p
                v-if="isVoided(row) && row.void_reason"
                class="mt-1 max-w-48 truncate text-theme-xs text-gray-500 dark:text-gray-400"
                :title="row.void_reason"
            >
                {{ row.void_reason }}
            </p>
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
