<script setup lang="ts">
import { Eye, ScrollText } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { AUDIT_LOG_EXPORT_URL, getAuditLog, listAuditLogs } from '@/api/admin';
import AuditEventBadge from '@/components/admin/audit/AuditEventBadge.vue';
import AuditLogDrawer from '@/components/admin/audit/AuditLogDrawer.vue';
import SuggestionSelect from '@/components/admin/audit/SuggestionSelect.vue';
import UserFilterSelect from '@/components/admin/audit/UserFilterSelect.vue';
import { changedFieldCount } from '@/components/admin/audit/auditDiff';
import {
    AUDIT_EVENT_OPTIONS,
    AUDIT_SUBJECT_OPTIONS,
} from '@/components/admin/audit/auditOptions';
import { adminErrorMessage } from '@/components/admin/errors';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import DateRangePicker from '@/components/ui/DateRangePicker.vue';
import ExportMenu from '@/components/ui/ExportMenu.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import type { TableColumn } from '@/components/ui/types';
import { useTable } from '@/composables/useTable';
import type { AuditLog } from '@/types/admin';
import type { DateRange } from '@/utils/dateRange';
import { formatDateTime, formatRelativeTime } from '@/utils/format';

const ROUTE_NAME = 'admin.audit-logs.index';

const route = useRoute();
const router = useRouter();

const table = useTable<AuditLog>(
    (params, { signal }) => listAuditLogs(params, { signal }),
    {
        defaultSort: '-created_at',
        defaultFilters: {
            user_id: null,
            event: null,
            auditable_type: null,
            date_from: null,
            date_to: null,
        },
    },
);

const columns: TableColumn[] = [
    { key: 'created_at', label: 'Time', sortable: true },
    { key: 'user', label: 'User' },
    { key: 'event', label: 'Event', sortable: true },
    { key: 'subject', label: 'Subject', hideBelow: 'md' },
    { key: 'ip_address', label: 'IP address', hideBelow: 'lg' },
    { key: 'changes', label: 'Changes', hideBelow: 'xl', align: 'right' },
];

/* ---------------- Filters ---------------- */

function filterText(key: string): string | null {
    const value = table.params.filter[key];
    return value === null || value === undefined || value === ''
        ? null
        : String(value);
}

const userFilter = computed<string | number | null>({
    get: () => {
        const value = filterText('user_id');
        if (value === null) {
            return null;
        }
        const id = Number(value);
        return Number.isInteger(id) && id > 0 ? id : value;
    },
    set: (value) => table.setFilter('user_id', value ?? null),
});

/** Name of the filtered user when it appears in the current page. */
const userFilterLabel = computed(() => {
    const id = userFilter.value;
    if (id === null) {
        return undefined;
    }
    const match = table.rows.find((row) => row.user?.id === Number(id));
    return match?.user?.name;
});

const eventFilter = computed<string | null>({
    get: () => filterText('event'),
    set: (value) => table.setFilter('event', value),
});

const subjectFilter = computed<string | null>({
    get: () => filterText('auditable_type'),
    set: (value) => table.setFilter('auditable_type', value),
});

const dateRange = computed<DateRange>({
    get: () => ({ from: filterText('date_from'), to: filterText('date_to') }),
    set: (range) =>
        table.setFilters({
            date_from: range.from ?? null,
            date_to: range.to ?? null,
        }),
});

/** Same filters as the list (ExportMenu drops page/per_page). */
const exportParams = computed(() => ({
    search: table.params.search.trim(),
    filter: { ...table.params.filter },
    sort: table.params.sort,
}));

/* ---------------- Detail drawer (?log=ID) ---------------- */

const detail = reactive<{
    open: boolean;
    log: AuditLog | null;
    loading: boolean;
    error: string | null;
}>({ open: false, log: null, loading: false, error: null });

let detailRequest = 0;

function queryLogId(): number | null {
    const raw = route.query.log;
    const value = Array.isArray(raw) ? raw[0] : raw;
    if (typeof value !== 'string' || !/^\d+$/.test(value)) {
        return null;
    }
    const id = Number(value);
    return id > 0 ? id : null;
}

function setLogQuery(id: number | null): void {
    const query: LocationQueryRaw = { ...route.query };
    if (id === null) {
        delete query.log;
    } else {
        query.log = String(id);
    }
    void router.replace({ query });
}

function showLog(log: AuditLog): void {
    detailRequest += 1;
    detail.log = log;
    detail.error = null;
    detail.loading = false;
    detail.open = true;
}

function openLog(log: AuditLog): void {
    showLog(log);
    if (queryLogId() !== log.id) {
        setLogQuery(log.id);
    }
}

async function loadLog(id: number): Promise<void> {
    const cached = table.rows.find((row) => row.id === id);
    if (cached) {
        showLog(cached);
        return;
    }
    detailRequest += 1;
    const current = detailRequest;
    detail.log = null;
    detail.error = null;
    detail.loading = true;
    detail.open = true;
    try {
        const response = await getAuditLog(id);
        if (current === detailRequest) {
            detail.log = response.data;
        }
    } catch (error: unknown) {
        if (current === detailRequest) {
            detail.error = adminErrorMessage(error);
        }
    } finally {
        if (current === detailRequest) {
            detail.loading = false;
        }
    }
}

function retryDetail(): void {
    const id = queryLogId();
    if (id !== null) {
        void loadLog(id);
    }
}

// Closing the drawer removes ?log= so the URL always reflects what is shown.
watch(
    () => detail.open,
    (open) => {
        if (!open && queryLogId() !== null && route.name === ROUTE_NAME) {
            setLogQuery(null);
        }
    },
);

// Deep links and back/forward: open (or close) the entry named in the URL.
watch(
    () => route.query.log,
    () => {
        if (route.name !== ROUTE_NAME) {
            return;
        }
        const id = queryLogId();
        if (id === null) {
            detail.open = false;
            return;
        }
        if (detail.open && detail.log?.id === id) {
            return;
        }
        void loadLog(id);
    },
    { immediate: true },
);

function changesLabel(log: AuditLog): string {
    const count = changedFieldCount(log.old_values, log.new_values);
    return count === 0 ? '—' : count === 1 ? '1 field' : `${count} fields`;
}
</script>

<template>
    <div>
        <PageHeader
            title="Audit logs"
            description="Who changed what, and when: every create, update and delete, plus business events such as postings, payments and role changes."
        >
            <template #actions>
                <ExportMenu
                    :url="AUDIT_LOG_EXPORT_URL"
                    :params="exportParams"
                    permission="audit_logs.export"
                    filename="audit-logs"
                />
            </template>
        </PageHeader>

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search user, event, IP or ID…"
                label="Search audit logs"
                class="sm:w-64"
            />
            <UserFilterSelect
                v-model="userFilter"
                :initial-label="userFilterLabel"
                placeholder="All users"
                class="w-full sm:w-52"
            />
            <SuggestionSelect
                v-model="eventFilter"
                :options="AUDIT_EVENT_OPTIONS"
                label="Event"
                placeholder="All events"
                class="w-full sm:w-52"
            />
            <SuggestionSelect
                v-model="subjectFilter"
                :options="AUDIT_SUBJECT_OPTIONS"
                label="Subject type"
                placeholder="All subjects"
                class="w-full sm:w-48"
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
            :empty-icon="ScrollText"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching audit entries'
                    : 'No audit entries yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try a wider date range or clear the filters.'
                    : 'Changes made in the system will appear here.'
            "
            caption="Audit logs"
            actions-label="View"
            clickable-rows
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
            @row-click="openLog"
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

            <template #cell-user="{ row }">
                <div v-if="row.user" class="flex min-w-0 items-center gap-2.5">
                    <AppAvatar :name="row.user.name" size="sm" decorative />
                    <div class="min-w-0">
                        <p
                            class="truncate font-medium text-gray-800 dark:text-white/90"
                        >
                            {{ row.user.name }}
                        </p>
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.user.email }}
                        </p>
                    </div>
                </div>
                <span v-else class="text-gray-500 italic dark:text-gray-400"
                    >System</span
                >
            </template>

            <template #cell-event="{ row }">
                <AuditEventBadge :event="row.event" :label="row.event_label" />
                <p
                    v-if="row.subject"
                    class="mt-1 truncate text-theme-xs text-gray-500 md:hidden dark:text-gray-400"
                >
                    {{ row.subject }}
                </p>
            </template>

            <template #cell-subject="{ row }">
                <span
                    v-if="row.subject"
                    class="whitespace-nowrap text-gray-700 dark:text-gray-300"
                    >{{ row.subject }}</span
                >
                <span v-else class="text-gray-400 dark:text-gray-500">—</span>
            </template>

            <template #cell-ip_address="{ row }">
                <span class="font-mono text-theme-xs whitespace-nowrap">{{
                    row.ip_address || '—'
                }}</span>
            </template>

            <template #cell-changes="{ row }">
                <span
                    class="whitespace-nowrap text-gray-600 dark:text-gray-400"
                    >{{ changesLabel(row) }}</span
                >
            </template>

            <template #actions="{ row }">
                <AppButton
                    variant="ghost"
                    size="sm"
                    :icon="Eye"
                    :aria-label="`View audit entry #${row.id}`"
                    @click="openLog(row)"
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

        <AuditLogDrawer
            v-model:open="detail.open"
            :log="detail.log"
            :loading="detail.loading"
            :error="detail.error"
            @retry="retryDetail"
        />
    </div>
</template>
