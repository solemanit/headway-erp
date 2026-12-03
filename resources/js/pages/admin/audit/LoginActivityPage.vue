<script setup lang="ts">
import {
    LogIn,
    Monitor,
    MonitorSmartphone,
    Smartphone,
    Tablet,
} from '@lucide/vue';
import { computed, type Component } from 'vue';
import { listLoginActivities } from '@/api/admin';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import DateRangePicker from '@/components/ui/DateRangePicker.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { TableColumn } from '@/components/ui/types';
import { useTable } from '@/composables/useTable';
import type { LoginActivity } from '@/types/admin';
import type { DateRange } from '@/utils/dateRange';
import { formatDateTime, formatRelativeTime } from '@/utils/format';

const table = useTable<LoginActivity>(
    (params, { signal }) => listLoginActivities(params, { signal }),
    {
        defaultSort: '-created_at',
        defaultFilters: { status: null, date_from: null, date_to: null },
    },
);

const columns: TableColumn[] = [
    { key: 'created_at', label: 'Time', sortable: true },
    { key: 'email', label: 'User / email', sortable: true },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'reason_label', label: 'Reason', hideBelow: 'lg' },
    { key: 'ip_address', label: 'IP address', hideBelow: 'md' },
    { key: 'browser', label: 'Browser / device', hideBelow: 'xl' },
];

const statusOptions = [
    { value: 'success', label: 'Successful sign-in' },
    { value: 'failed', label: 'Failed' },
    { value: 'blocked', label: 'Blocked' },
    { value: 'logout', label: 'Sign-out' },
];

function filterText(key: string): string | null {
    const value = table.params.filter[key];
    return value === null || value === undefined || value === ''
        ? null
        : String(value);
}

const statusFilter = computed({
    get: () => filterText('status'),
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setFilter(
            'status',
            typeof value === 'string' && value !== '' ? value : null,
        ),
});

const dateRange = computed<DateRange>({
    get: () => ({ from: filterText('date_from'), to: filterText('date_to') }),
    set: (range) =>
        table.setFilters({
            date_from: range.from ?? null,
            date_to: range.to ?? null,
        }),
});

const DEVICE_ICONS: Record<string, Component> = {
    desktop: Monitor,
    mobile: Smartphone,
    tablet: Tablet,
};

function deviceIcon(device: string | null): Component {
    return (device && DEVICE_ICONS[device]) || MonitorSmartphone;
}

function clientLabel(activity: LoginActivity): string {
    if (activity.browser && activity.platform) {
        return `${activity.browser} on ${activity.platform}`;
    }
    return activity.browser ?? activity.platform ?? 'Unknown client';
}
</script>

<template>
    <div>
        <PageHeader
            title="Login activity"
            description="Sign-ins, sign-outs, failed attempts and rate-limited (blocked) logins across all accounts."
        />

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search email or IP address…"
                label="Search login activity"
                class="sm:w-64"
            />
            <FilterDropdown
                v-model="statusFilter"
                label="Status"
                :options="statusOptions"
            />
            <DateRangePicker
                v-model="dateRange"
                label="Date range"
                placeholder="Any date"
                hide-label
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="LogIn"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching activity'
                    : 'No login activity yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try a wider date range or clear the filters.'
                    : 'Sign-ins and failed attempts will be recorded here.'
            "
            caption="Login activity"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-created_at="{ row }">
                <div class="whitespace-nowrap">
                    <span class="block text-gray-800 dark:text-white/90">{{
                        formatDateTime(row.created_at)
                    }}</span>
                    <span
                        class="text-theme-xs text-gray-500 dark:text-gray-400"
                        >{{ formatRelativeTime(row.created_at) }}</span
                    >
                </div>
            </template>

            <template #cell-email="{ row }">
                <div class="flex min-w-0 items-center gap-2.5">
                    <AppAvatar
                        :name="row.user?.name ?? row.email"
                        size="sm"
                        decorative
                    />
                    <div class="min-w-0">
                        <p
                            class="truncate font-medium text-gray-800 dark:text-white/90"
                        >
                            {{ row.user?.name ?? 'Unknown account' }}
                        </p>
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.email || '—' }}
                        </p>
                    </div>
                </div>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status_label" />
                <p
                    v-if="row.reason_label"
                    class="mt-1 max-w-48 truncate text-theme-xs text-gray-500 lg:hidden dark:text-gray-400"
                    :title="row.reason_label"
                >
                    {{ row.reason_label }}
                </p>
            </template>

            <template #cell-reason_label="{ row }">
                <span
                    v-if="row.reason_label"
                    class="text-gray-700 dark:text-gray-300"
                    :title="row.reason ?? undefined"
                    >{{ row.reason_label }}</span
                >
                <span v-else class="text-gray-400 dark:text-gray-500">—</span>
            </template>

            <template #cell-ip_address="{ row }">
                <span class="font-mono text-theme-xs whitespace-nowrap">{{
                    row.ip_address || '—'
                }}</span>
            </template>

            <template #cell-browser="{ row }">
                <div
                    class="flex max-w-64 items-center gap-2"
                    :title="row.user_agent ?? undefined"
                >
                    <component
                        :is="deviceIcon(row.device)"
                        class="size-4 shrink-0 text-gray-400"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p class="truncate text-gray-700 dark:text-gray-300">
                            {{ clientLabel(row) }}
                        </p>
                        <p
                            v-if="row.device && row.device !== 'unknown'"
                            class="text-theme-xs text-gray-500 capitalize dark:text-gray-400"
                        >
                            {{ row.device }}
                        </p>
                    </div>
                </div>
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
