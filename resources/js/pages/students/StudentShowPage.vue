<script setup lang="ts">
import {
    ArrowLeft,
    CalendarCheck,
    ChevronDown,
    Download,
    ExternalLink,
    FileText,
    GraduationCap,
    HandCoins,
    Pencil,
    Printer,
    ReceiptText,
    RefreshCcw,
    RotateCcw,
    SearchX,
    Trash,
    TriangleExclamationPoint,
    Wallet,
} from '@lucide/vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    deleteStudent,
    downloadRegistrationForm,
    getStudent,
    openRegistrationForm,
    printRegistrationForm,
} from '@/api/students';
import { ApiError, isApiError } from '@/api/types';
import Breadcrumbs from '@/components/layout/Breadcrumbs.vue';
import StudentEnrollmentsTab from '@/components/students/StudentEnrollmentsTab.vue';
import StudentInvoicesTab from '@/components/students/StudentInvoicesTab.vue';
import StudentPaymentsTab from '@/components/students/StudentPaymentsTab.vue';
import StudentProfileDetails from '@/components/students/StudentProfileDetails.vue';
import StudentProfileHeader from '@/components/students/StudentProfileHeader.vue';
import StudentStatusModal from '@/components/students/StudentStatusModal.vue';
import { isPositiveAmount } from '@/components/students/studentOptions';
import {
    canSeeStudentTab,
    studentProfileTabs,
} from '@/components/students/studentTabs';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import StatisticsCard from '@/components/ui/StatisticsCard.vue';
import type { DropdownItem } from '@/components/ui/types';
import type { BreadcrumbItem } from '@/composables/useBreadcrumbs';
import { useConfirm } from '@/composables/useConfirm';
import { useMoney } from '@/composables/useMoney';
import { useToast } from '@/composables/useToast';
import { applyDocumentTitle } from '@/router/guards';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import type { StudentProfile } from '@/types/students';
import { formatNumber, pluralize } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const settings = useSettingsStore();
const money = useMoney();
const toast = useToast();
const { confirm } = useConfirm();

const student = shallowRef<StudentProfile | null>(null);
const loading = ref(true);
const loadError = ref<ApiError | null>(null);

/* ---------------- Loading ---------------- */

const studentId = computed(() => Number(route.params.id));

let requestId = 0;

function applyStudent(profile: StudentProfile): void {
    student.value = profile;
    applyDocumentTitle(`${profile.name} · Students`, settings.instituteName);
}

async function load(id: number): Promise<void> {
    requestId += 1;
    const current = requestId;
    loading.value = true;
    loadError.value = null;
    try {
        const response = await getStudent(id);
        if (current === requestId) {
            applyStudent(response.data);
        }
    } catch (error: unknown) {
        if (current !== requestId) {
            return;
        }
        student.value = null;
        loadError.value = isApiError(error)
            ? error
            : new ApiError({
                  status: 0,
                  message: 'Unable to load the student. Please try again.',
              });
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}

watch(
    studentId,
    (id) => {
        if (Number.isInteger(id) && id > 0) {
            // Another student (the page instance is reused): show the skeleton.
            if (student.value && student.value.id !== id) {
                student.value = null;
            }
            void load(id);
        }
    },
    { immediate: true },
);

function reload(): void {
    if (student.value) {
        void load(student.value.id);
    }
}

/* ---------------- Tabs ---------------- */

const activeTab = ref('profile');

const tabs = computed(() =>
    student.value
        ? studentProfileTabs(student.value, (permission) =>
              auth.can(permission),
          )
        : [],
);

function tabLink(tab: 'enrollments' | 'invoices' | 'payments') {
    const current = student.value;
    if (
        !current ||
        !canSeeStudentTab(tab, current.can, (permission) =>
            auth.can(permission),
        )
    ) {
        return undefined;
    }
    return { query: { ...route.query, tab } };
}

/* ---------------- Summary ---------------- */

const summary = computed(() => student.value?.summary ?? null);
const hasDue = computed(() => isPositiveAmount(summary.value?.total_due));

/* ---------------- Actions ---------------- */

const statusOpen = ref(false);
const documentBusy = ref(false);

const enrollLink = computed(() =>
    student.value
        ? {
              path: '/enrollments/create',
              query: { student_id: String(student.value.id) },
          }
        : undefined,
);

/** Errors the HTTP layer already announces (avoid double toasts). */
function announcedGlobally(error: ApiError): boolean {
    return (
        error.status === 0 ||
        error.status === 401 ||
        error.status === 403 ||
        error.status === 419 ||
        error.status === 429 ||
        error.status >= 500
    );
}

async function runDocument(action: () => Promise<void>): Promise<void> {
    if (documentBusy.value) {
        return;
    }
    documentBusy.value = true;
    try {
        await action();
    } catch (error: unknown) {
        if (!isApiError(error)) {
            toast.error(
                'The registration form could not be generated. Please try again.',
            );
        } else if (!announcedGlobally(error)) {
            toast.error(error.message);
        }
    } finally {
        documentBusy.value = false;
    }
}

const registrationItems = computed<DropdownItem[]>(() => {
    const current = student.value;
    if (!current?.can.print) {
        return [];
    }
    return [
        {
            label: 'Open PDF',
            icon: ExternalLink,
            permission: 'students.print',
            onSelect: () =>
                void runDocument(() =>
                    openRegistrationForm(current.id, current.student_code),
                ),
        },
        {
            label: 'Download PDF',
            icon: Download,
            permission: 'students.print',
            onSelect: () =>
                void runDocument(() =>
                    downloadRegistrationForm(current.id, current.student_code),
                ),
        },
        {
            label: 'Print',
            icon: Printer,
            permission: 'students.print',
            onSelect: () =>
                void runDocument(() => printRegistrationForm(current.id)),
        },
    ];
});

function onUpdated(updated: StudentProfile): void {
    applyStudent(updated);
}

async function remove(): Promise<void> {
    const current = student.value;
    if (!current) {
        return;
    }
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete student?',
        message: `${current.name} (${current.student_code}) will be removed from the student register. This is only possible while the student has no enrollments.`,
        confirmText: 'Delete student',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deleteStudent(current.id);
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Student deleted.');
        await router.push({ name: 'students.index' });
    }
}

/* ---------------- Header ---------------- */

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { label: 'Dashboard', to: '/' },
    { label: 'Students', to: '/students' },
    { label: student.value?.name ?? 'Student Profile' },
]);

const notFound = computed(() => loadError.value?.status === 404);
</script>

<template>
    <div>
        <div class="no-print mb-3 flex items-center justify-between gap-3">
            <Breadcrumbs :items="breadcrumbs" />
            <AppButton
                v-if="student"
                variant="ghost"
                size="sm"
                :icon="RotateCcw"
                :loading="loading"
                aria-label="Refresh"
                @click="reload"
            />
        </div>

        <!-- Loading -->
        <template v-if="loading && !student">
            <div
                class="mb-6 flex items-center gap-5 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]"
                aria-busy="true"
            >
                <SkeletonBlock class="size-20 shrink-0" rounded="full" />
                <div class="flex-1 space-y-3">
                    <SkeletonBlock class="h-7 w-64 max-w-full" />
                    <SkeletonBlock class="h-4 w-40" />
                    <SkeletonBlock class="h-4 w-80 max-w-full" />
                </div>
            </div>
            <div
                class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <SkeletonBlock
                    v-for="card in 4"
                    :key="card"
                    class="h-36"
                    rounded="xl"
                />
            </div>
            <SkeletonBlock class="mb-6 h-10 w-96 max-w-full" rounded="lg" />
            <SkeletonBlock class="h-72" rounded="xl" />
        </template>

        <!-- Error / not found -->
        <div
            v-else-if="loadError && !student"
            class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        >
            <EmptyState
                :icon="notFound ? SearchX : TriangleExclamationPoint"
                :title="
                    notFound
                        ? 'Student not found'
                        : 'Unable to load the student'
                "
                :description="
                    notFound
                        ? 'The student may have been deleted. Go back to the student list to find another one.'
                        : loadError.message
                "
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="ArrowLeft"
                    :to="{ name: 'students.index' }"
                    >All students</AppButton
                >
                <AppButton
                    v-if="!notFound"
                    size="sm"
                    :icon="RotateCcw"
                    @click="load(studentId)"
                    >Retry</AppButton
                >
            </EmptyState>
        </div>

        <template v-else-if="student">
            <StudentProfileHeader :student="student" @updated="onUpdated">
                <template #actions>
                    <AppButton
                        v-if="student.can.enroll && $can('enrollments.create')"
                        :icon="GraduationCap"
                        :to="enrollLink"
                        >Enroll in course</AppButton
                    >
                    <AppButton
                        v-if="student.can.edit && $can('students.edit')"
                        variant="outline"
                        :icon="Pencil"
                        :to="{
                            name: 'students.edit',
                            params: { id: student.id },
                        }"
                        >Edit</AppButton
                    >
                    <AppButton
                        v-if="
                            student.can.change_status && $can('students.edit')
                        "
                        variant="outline"
                        :icon="RefreshCcw"
                        @click="statusOpen = true"
                        >Change status</AppButton
                    >
                    <AppDropdown
                        v-if="registrationItems.length > 0"
                        :items="registrationItems"
                        label="Registration form"
                    >
                        <template #trigger>
                            <AppButton
                                variant="outline"
                                :icon="FileText"
                                :icon-right="ChevronDown"
                                :loading="documentBusy"
                                >Registration form</AppButton
                            >
                        </template>
                    </AppDropdown>
                    <AppButton
                        v-if="student.can.delete && $can('students.delete')"
                        variant="ghost"
                        :icon="Trash"
                        class="text-error-600 hover:bg-error-50 hover:text-error-700 dark:text-error-400 dark:hover:bg-error-500/10"
                        @click="remove"
                        >Delete</AppButton
                    >
                </template>
            </StudentProfileHeader>

            <!-- Summary -->
            <div
                v-if="summary"
                class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <StatisticsCard
                    title="Total billed"
                    :value="money.format(summary.total_billed)"
                    :icon="ReceiptText"
                    tone="brand"
                    description="Invoices issued, excluding cancelled ones"
                    :to="tabLink('invoices')"
                />
                <StatisticsCard
                    title="Total paid"
                    :value="money.format(summary.total_paid)"
                    :icon="Wallet"
                    tone="success"
                    description="Completed payments (voided excluded)"
                    :to="tabLink('payments')"
                />
                <StatisticsCard
                    title="Total due"
                    :value="money.format(summary.total_due)"
                    :icon="HandCoins"
                    :tone="hasDue ? 'error' : 'success'"
                    :description="
                        hasDue
                            ? 'Outstanding on unpaid invoices'
                            : 'Nothing outstanding'
                    "
                    :to="tabLink('invoices')"
                    :class="
                        hasDue
                            ? '[&_h4]:text-error-600 dark:[&_h4]:text-error-400'
                            : undefined
                    "
                />
                <StatisticsCard
                    title="Enrollments"
                    :value="formatNumber(summary.enrollments_count)"
                    :icon="CalendarCheck"
                    tone="info"
                    :description="
                        pluralize(
                            summary.active_enrollments_count,
                            'active enrollment',
                        )
                    "
                    :to="tabLink('enrollments')"
                />
            </div>

            <!-- Tabs -->
            <AppTabs v-model="activeTab" :tabs="tabs" sync-query="tab">
                <template #profile>
                    <StudentProfileDetails :student="student" />
                </template>
                <template #enrollments>
                    <StudentEnrollmentsTab
                        :key="student.id"
                        :student-id="student.id"
                        :can-enroll="
                            student.can.enroll && $can('enrollments.create')
                        "
                    />
                </template>
                <template #invoices>
                    <StudentInvoicesTab
                        :key="student.id"
                        :student-id="student.id"
                    />
                </template>
                <template #payments>
                    <StudentPaymentsTab
                        :key="student.id"
                        :student-id="student.id"
                    />
                </template>
            </AppTabs>

            <StudentStatusModal
                v-model:open="statusOpen"
                :student="student"
                @updated="onUpdated"
            />
        </template>
    </div>
</template>
