<script setup lang="ts">
import {
    ArrowRight,
    Check,
    Copy,
    ExternalLink,
    FileSearch,
    RotateCcw,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { RouterLink, useRouter, type RouteLocationRaw } from 'vue-router';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import DescriptionList from '@/components/ui/DescriptionList.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormSwitch from '@/components/ui/FormSwitch.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import type { AuditLog } from '@/types/admin';
import { cn } from '@/utils/cn';
import { formatDateTime, formatRelativeTime, humanize } from '@/utils/format';
import AuditEventBadge from './AuditEventBadge.vue';
import AuditValue from './AuditValue.vue';
import { buildAuditDiff, type AuditDiffStatus } from './auditDiff';

/** Detail of one audit entry: who/when/where, old → new values and metadata. */
const props = withDefaults(
    defineProps<{
        log: AuditLog | null;
        loading?: boolean;
        error?: string | null;
    }>(),
    { loading: false, error: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ retry: [] }>();

const router = useRouter();

const showUnchanged = ref(false);
const copied = ref(false);

watch(
    () => props.log?.id,
    () => {
        showUnchanged.value = false;
        copied.value = false;
    },
);

const diff = computed(() =>
    props.log ? buildAuditDiff(props.log.old_values, props.log.new_values) : [],
);
const unchangedCount = computed(
    () => diff.value.filter((row) => row.status === 'unchanged').length,
);
const visibleDiff = computed(() =>
    showUnchanged.value
        ? diff.value
        : diff.value.filter((row) => row.status !== 'unchanged'),
);
const metaEntries = computed(() =>
    Object.entries(props.log?.meta ?? {}).map(([key, value]) => ({
        key,
        label: humanize(key),
        value,
    })),
);

const STATUS_LABELS: Record<AuditDiffStatus, string> = {
    added: 'Added',
    removed: 'Removed',
    changed: 'Changed',
    unchanged: 'Unchanged',
};
const STATUS_TONES = {
    added: 'success',
    removed: 'error',
    changed: 'warning',
    unchanged: 'gray',
} as const;

function rowClass(status: AuditDiffStatus): string {
    switch (status) {
        case 'changed':
            return 'bg-warning-50/60 dark:bg-warning-500/[0.07]';
        case 'added':
            return 'bg-success-50/60 dark:bg-success-500/[0.07]';
        case 'removed':
            return 'bg-error-50/60 dark:bg-error-500/[0.07]';
        default:
            return '';
    }
}

/** SPA pages for subjects that have one (only linked when the route exists). */
const SUBJECT_ROUTES: Record<string, (id: string) => string> = {
    Student: (id) => `/students/${id}`,
    Course: (id) => `/courses/${id}`,
    Batch: (id) => `/batches/${id}`,
    Enrollment: (id) => `/enrollments/${id}`,
    Invoice: (id) => `/invoices/${id}`,
    Payment: (id) => `/payments/${id}`,
    Expense: (id) => `/expenses/${id}`,
    JournalEntry: (id) => `/accounting/vouchers/${id}`,
    Employee: (id) => `/hr/employees/${id}`,
};

const subjectLink = computed<RouteLocationRaw | null>(() => {
    const log = props.log;
    if (!log?.auditable_type || log.auditable_id === null) {
        return null;
    }
    const build = SUBJECT_ROUTES[log.auditable_type];
    if (!build) {
        return null;
    }
    const path = build(String(log.auditable_id));
    const resolved = router.resolve(path);
    return resolved.matched.length > 0 && resolved.name !== 'not-found'
        ? path
        : null;
});

const details = computed(() => {
    const log = props.log;
    if (!log) {
        return [];
    }
    return [
        { key: 'user', label: 'User' },
        { key: 'time', label: 'When' },
        { key: 'subject', label: 'Subject' },
        { label: 'IP address', value: log.ip_address },
        { key: 'agent', label: 'Browser / client', span: 'full' as const },
        { key: 'url', label: 'Request', span: 'full' as const },
    ];
});

async function copyJson(): Promise<void> {
    if (!props.log || typeof navigator === 'undefined') {
        return;
    }
    try {
        await navigator.clipboard.writeText(JSON.stringify(props.log, null, 2));
        copied.value = true;
        window.setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        // Clipboard access can be denied; the raw JSON stays selectable below.
    }
}
</script>

<template>
    <AppDrawer
        v-model:open="open"
        :title="log ? `Audit entry #${log.id}` : 'Audit entry'"
        :description="
            log
                ? `${log.event_label || humanize(log.event)} · ${formatDateTime(log.created_at)}`
                : undefined
        "
        size="lg"
    >
        <div v-if="loading && !log" class="space-y-4" aria-busy="true">
            <SkeletonBlock class="h-6 w-40" />
            <SkeletonBlock :lines="4" />
            <SkeletonBlock class="h-40 w-full" rounded="xl" />
        </div>

        <EmptyState
            v-else-if="error && !log"
            :icon="FileSearch"
            title="Unable to load this entry"
            :description="error"
            compact
        >
            <AppButton
                variant="outline"
                size="sm"
                :icon="RotateCcw"
                @click="emit('retry')"
                >Retry</AppButton
            >
        </EmptyState>

        <div v-else-if="log" class="space-y-6">
            <div class="flex flex-wrap items-center gap-2">
                <AuditEventBadge :event="log.event" :label="log.event_label" />
                <code
                    class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-theme-xs text-gray-600 dark:bg-white/5 dark:text-gray-300"
                    >{{ log.event }}</code
                >
            </div>

            <DescriptionList :items="details" :columns="2">
                <template #item-user>
                    <div v-if="log.user" class="flex items-center gap-2.5">
                        <AppAvatar :name="log.user.name" size="sm" decorative />
                        <div class="min-w-0">
                            <p class="truncate">{{ log.user.name }}</p>
                            <p
                                class="truncate text-theme-xs font-normal text-gray-500 dark:text-gray-400"
                            >
                                {{ log.user.email }}
                            </p>
                        </div>
                    </div>
                    <span v-else class="text-gray-500 dark:text-gray-400"
                        >System / automated</span
                    >
                </template>
                <template #item-time>
                    {{ formatDateTime(log.created_at) }}
                    <span
                        class="block text-theme-xs font-normal text-gray-500 dark:text-gray-400"
                        >{{ formatRelativeTime(log.created_at) }}</span
                    >
                </template>
                <template #item-subject>
                    <template v-if="log.subject">
                        {{ log.subject }}
                        <RouterLink
                            v-if="subjectLink"
                            :to="subjectLink"
                            class="mt-0.5 flex w-fit items-center gap-1 text-theme-xs font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400"
                        >
                            Open record
                            <ArrowRight class="size-3.5" aria-hidden="true" />
                        </RouterLink>
                    </template>
                    <span v-else class="text-gray-500 dark:text-gray-400"
                        >—</span
                    >
                </template>
                <template #item-agent>
                    <span
                        class="text-theme-xs font-normal break-all text-gray-600 dark:text-gray-300"
                        >{{ log.user_agent || '—' }}</span
                    >
                </template>
                <template #item-url>
                    <span
                        v-if="log.url"
                        class="flex items-start gap-1.5 font-mono text-theme-xs font-normal break-all text-gray-600 dark:text-gray-300"
                    >
                        <ExternalLink
                            class="mt-0.5 size-3.5 shrink-0 text-gray-400"
                            aria-hidden="true"
                        />
                        {{ log.url }}
                    </span>
                    <span v-else class="text-gray-500 dark:text-gray-400"
                        >—</span
                    >
                </template>
            </DescriptionList>

            <!-- Changes -->
            <section aria-labelledby="audit-changes-heading">
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-3"
                >
                    <h3
                        id="audit-changes-heading"
                        class="text-sm font-semibold text-gray-800 dark:text-white/90"
                    >
                        Changes
                        <span
                            class="ml-1 font-normal text-gray-500 dark:text-gray-400"
                            >({{ diff.length - unchangedCount }})</span
                        >
                    </h3>
                    <FormSwitch
                        v-if="unchangedCount > 0"
                        v-model="showUnchanged"
                        :label="`Show unchanged (${unchangedCount})`"
                    />
                </div>

                <p
                    v-if="diff.length === 0"
                    class="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
                >
                    This entry recorded no field values.
                </p>
                <div
                    v-else
                    class="custom-scrollbar overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800"
                >
                    <table class="w-full min-w-[32rem] text-sm">
                        <caption class="sr-only">
                            Old and new values
                        </caption>
                        <thead>
                            <tr
                                class="border-b border-gray-200 bg-gray-50 text-left text-theme-xs font-medium text-gray-500 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-400"
                            >
                                <th scope="col" class="w-1/4 px-3 py-2.5">
                                    Field
                                </th>
                                <th scope="col" class="px-3 py-2.5">Before</th>
                                <th scope="col" class="px-3 py-2.5">After</th>
                            </tr>
                        </thead>
                        <tbody
                            class="divide-y divide-gray-100 dark:divide-gray-800"
                        >
                            <tr
                                v-for="row in visibleDiff"
                                :key="row.key"
                                :class="rowClass(row.status)"
                                :data-status="row.status"
                            >
                                <th
                                    scope="row"
                                    class="px-3 py-2.5 text-left align-top font-normal"
                                >
                                    <span
                                        class="block font-medium text-gray-800 dark:text-white/90"
                                        >{{ row.label }}</span
                                    >
                                    <span
                                        class="mt-0.5 flex flex-wrap items-center gap-1.5"
                                    >
                                        <code
                                            class="font-mono text-[11px] text-gray-400 dark:text-gray-500"
                                            >{{ row.key }}</code
                                        >
                                        <AppBadge
                                            v-if="row.status !== 'unchanged'"
                                            :tone="STATUS_TONES[row.status]"
                                            >{{
                                                STATUS_LABELS[row.status]
                                            }}</AppBadge
                                        >
                                    </span>
                                </th>
                                <td
                                    :class="
                                        cn(
                                            'px-3 py-2.5 align-top text-gray-700 dark:text-gray-300',
                                            row.status === 'changed' &&
                                                'text-error-700 line-through decoration-error-300 dark:text-error-400 dark:decoration-error-500/50',
                                        )
                                    "
                                >
                                    <AuditValue
                                        :value="row.before"
                                        :present="row.hasBefore"
                                    />
                                </td>
                                <td
                                    :class="
                                        cn(
                                            'px-3 py-2.5 align-top text-gray-700 dark:text-gray-300',
                                            row.status === 'changed' &&
                                                'font-medium text-success-700 dark:text-success-500',
                                        )
                                    "
                                >
                                    <AuditValue
                                        :value="row.after"
                                        :present="row.hasAfter"
                                    />
                                </td>
                            </tr>
                            <tr v-if="visibleDiff.length === 0">
                                <td
                                    colspan="3"
                                    class="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400"
                                >
                                    No field changed.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Metadata -->
            <section
                v-if="metaEntries.length > 0"
                aria-labelledby="audit-meta-heading"
            >
                <h3
                    id="audit-meta-heading"
                    class="mb-3 text-sm font-semibold text-gray-800 dark:text-white/90"
                >
                    Metadata
                </h3>
                <dl
                    class="divide-y divide-gray-100 rounded-xl border border-gray-200 dark:divide-gray-800 dark:border-gray-800"
                >
                    <div
                        v-for="entry in metaEntries"
                        :key="entry.key"
                        class="grid grid-cols-1 gap-1 px-3 py-2.5 text-sm sm:grid-cols-3 sm:gap-3"
                    >
                        <dt class="text-gray-500 dark:text-gray-400">
                            {{ entry.label }}
                            <code
                                class="block font-mono text-[11px] text-gray-400 dark:text-gray-500"
                                >{{ entry.key }}</code
                            >
                        </dt>
                        <dd
                            class="text-gray-800 sm:col-span-2 dark:text-white/90"
                        >
                            <AuditValue :value="entry.value" />
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Raw -->
            <details
                class="group rounded-xl border border-gray-200 dark:border-gray-800"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-3 px-3 py-2.5 text-sm font-medium text-gray-700 select-none dark:text-gray-300"
                >
                    Raw JSON
                    <span
                        class="text-theme-xs font-normal text-gray-400 group-open:hidden"
                        >Show</span
                    >
                    <span
                        class="hidden text-theme-xs font-normal text-gray-400 group-open:inline"
                        >Hide</span
                    >
                </summary>
                <div class="border-t border-gray-200 p-3 dark:border-gray-800">
                    <div class="mb-2 flex justify-end">
                        <AppButton
                            variant="ghost"
                            size="sm"
                            :icon="copied ? Check : Copy"
                            @click="copyJson"
                            >{{ copied ? 'Copied' : 'Copy' }}</AppButton
                        >
                    </div>
                    <pre
                        class="custom-scrollbar max-h-80 overflow-auto rounded-lg bg-gray-50 p-3 font-mono text-[11px] leading-relaxed text-gray-700 dark:bg-white/[0.04] dark:text-gray-300"
                        >{{ JSON.stringify(log, null, 2) }}</pre>
                </div>
            </details>
        </div>

        <template #footer>
            <AppButton variant="outline" @click="open = false">Close</AppButton>
        </template>
    </AppDrawer>
</template>
