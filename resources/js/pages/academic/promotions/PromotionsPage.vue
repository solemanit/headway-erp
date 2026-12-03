<script setup lang="ts">
import {
    CircleCheck,
    CirclePause,
    FlaskConical,
    Pencil,
    Plus,
    TicketPercent,
    Trash,
} from '@lucide/vue';
import { computed, reactive } from 'vue';
import { deletePromotion, listPromotions, updatePromotion } from '@/api/academic';
import { loadCourseOptions } from '@/components/academic/optionLoaders';
import PromotionFormDrawer from '@/components/academic/promotions/PromotionFormDrawer.vue';
import { promotionPayloadWith } from '@/components/academic/promotions/promotionForm';
import {
    formatDiscount,
    formatUsage,
    formatValidity,
    usagePercent,
} from '@/components/academic/promotions/promotionState';
import PromotionStateBadge from '@/components/academic/promotions/PromotionStateBadge.vue';
import PromotionTestModal from '@/components/academic/promotions/PromotionTestModal.vue';
import RemoteSelect from '@/components/academic/RemoteSelect.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import FormDate from '@/components/ui/FormDate.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import type { DropdownItem, TableColumn } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useMoney } from '@/composables/useMoney';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import type { Promotion } from '@/types/academic';

const auth = useAuthStore();
const toast = useToast();
const money = useMoney();
const { confirm } = useConfirm();

const table = useTable<Promotion>(
    (params, { signal }) => listPromotions(params, { signal }),
    {
        defaultSort: '-created_at',
        defaultFilters: { is_active: null, course_id: null, valid_on: null },
    },
);

const columns: TableColumn[] = [
    { key: 'code', label: 'Promotion', sortable: true },
    {
        key: 'discount_value',
        label: 'Discount',
        sortable: true,
        align: 'right',
    },
    { key: 'course', label: 'Course', hideBelow: 'md' },
    {
        key: 'validity',
        label: 'Validity',
        sortable: true,
        sortKey: 'starts_at',
        hideBelow: 'lg',
    },
    { key: 'status', label: 'State' },
    {
        key: 'usage',
        label: 'Usage',
        sortable: true,
        sortKey: 'used_count',
        align: 'right',
        hideBelow: 'sm',
    },
];

/* ---------------- Filters ---------------- */

type FilterInput = string | number | (string | number)[] | null | undefined;

const activeOptions = [
    { value: '1', label: 'Switched on' },
    { value: '0', label: 'Switched off' },
];

const activeFilter = computed({
    get: () => {
        const value = table.params.filter.is_active;
        return value === null || value === undefined ? null : String(value);
    },
    set: (value: FilterInput) =>
        table.setFilter(
            'is_active',
            Array.isArray(value) ? null : (value ?? null),
        ),
});

const courseFilter = computed(() => {
    const value = table.params.filter.course_id;
    return value === null || value === undefined || value === ''
        ? null
        : String(value);
});

function onCourseFilter(value: string | number | null | undefined): void {
    table.setFilter('course_id', value ?? null);
}

/** Label of the filtered course (restored from the URL) taken from the loaded rows. */
const courseFilterLabel = computed(() => {
    const id = courseFilter.value;
    const course = id
        ? table.rows.find((row) => String(row.course_id) === id)?.course
        : null;
    return course ? `${course.code} · ${course.name}` : undefined;
});

const validOnFilter = computed({
    get: () => {
        const value = table.params.filter.valid_on;
        return typeof value === 'string' && value !== '' ? value : null;
    },
    set: (value: string | null | undefined) =>
        table.setFilter('valid_on', value ?? null),
});

/** The course select box needs one of these (CoursePolicy::options). */
const canPickCourses = computed(() =>
    auth.can([
        'courses.view',
        'promotions.create',
        'promotions.edit',
        'enrollments.create',
        'enrollments.edit',
        'batches.create',
        'batches.edit',
    ]),
);

const courseFetcher = (search: string) => loadCourseOptions(search);

/* ---------------- Drawer & test tool ---------------- */

const drawer = reactive<{ open: boolean; promotion: Promotion | null }>({
    open: false,
    promotion: null,
});
const tester = reactive<{ open: boolean; code: string }>({
    open: false,
    code: '',
});

function openCreate(): void {
    drawer.promotion = null;
    drawer.open = true;
}

function openEdit(promotion: Promotion): void {
    drawer.promotion = promotion;
    drawer.open = true;
}

function openTester(code = ''): void {
    tester.code = code;
    tester.open = true;
}

/* ---------------- Actions ---------------- */

async function toggleActive(promotion: Promotion): Promise<void> {
    const activating = !promotion.is_active;
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: activating ? 'Switch promotion on?' : 'Switch promotion off?',
        message: activating
            ? `${promotion.code} can be applied again while it is within its dates and usage limit.`
            : `${promotion.code} will be refused for new enrollments until it is switched on again. Discounts already given are not changed.`,
        confirmText: activating ? 'Switch on' : 'Switch off',
        variant: activating ? 'success' : 'warning',
        icon: activating ? CircleCheck : CirclePause,
        onConfirm: async () => {
            const response = await updatePromotion(
                promotion.id,
                promotionPayloadWith(promotion, { is_active: activating }),
            );
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Promotion updated.');
        await table.reload();
    }
}

async function remove(promotion: Promotion): Promise<void> {
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete promotion?',
        message: `${promotion.code} · ${promotion.name} will be deleted. Codes that have already been used cannot be deleted — switch them off instead.`,
        confirmText: 'Delete promotion',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deletePromotion(promotion.id);
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Promotion deleted.');
        await table.reload();
    }
}

function actionsFor(promotion: Promotion): DropdownItem[] {
    const canEdit = promotion.can?.edit ?? auth.can('promotions.edit');
    const items: DropdownItem[] = [
        {
            label: 'Test this code',
            icon: FlaskConical,
            onSelect: () => openTester(promotion.code),
        },
    ];
    if (canEdit) {
        items.push(
            {
                label: 'Edit',
                icon: Pencil,
                onSelect: () => openEdit(promotion),
            },
            {
                label: promotion.is_active ? 'Switch off' : 'Switch on',
                icon: promotion.is_active ? CirclePause : CircleCheck,
                separatorBefore: true,
                onSelect: () => void toggleActive(promotion),
            },
        );
    }
    if (promotion.can?.delete ?? auth.can('promotions.delete')) {
        items.push({
            label: 'Delete',
            icon: Trash,
            variant: 'danger',
            separatorBefore: !canEdit,
            onSelect: () => void remove(promotion),
        });
    }

    return items;
}
</script>

<template>
    <div>
        <PageHeader
            title="Promotions"
            description="Promotion codes give a percentage or fixed discount on discount-eligible courses."
        >
            <template #actions>
                <AppButton
                    variant="outline"
                    :icon="FlaskConical"
                    @click="openTester()"
                    >Test code</AppButton
                >
                <AppButton
                    v-can="'promotions.create'"
                    :icon="Plus"
                    @click="openCreate"
                    >New promotion</AppButton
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
                label="Search promotions"
            />
            <FilterDropdown
                v-model="activeFilter"
                label="Switch"
                :options="activeOptions"
            />
            <RemoteSelect
                v-if="canPickCourses"
                :model-value="courseFilter"
                :fetcher="courseFetcher"
                label="Course"
                placeholder="All courses"
                :initial-label="courseFilterLabel"
                size="sm"
                hide-label
                class="w-full sm:w-64"
                @update:model-value="onCourseFilter"
            />
            <FormDate
                v-model="validOnFilter"
                label="Usable on"
                size="sm"
                hide-label
                class="w-full sm:w-44"
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="TicketPercent"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching promotions'
                    : 'No promotions yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or clear the filters.'
                    : 'Create a promotion code to offer discounts on eligible courses.'
            "
            caption="Promotions"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-code="{ row }">
                <div class="min-w-0">
                    <p
                        class="font-mono text-sm font-semibold tracking-wide text-gray-800 dark:text-white/90"
                    >
                        {{ row.code }}
                    </p>
                    <p
                        class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                    >
                        {{ row.name }}
                    </p>
                </div>
            </template>

            <template #cell-discount_value="{ row }">
                <span
                    class="font-medium whitespace-nowrap text-gray-800 dark:text-white/90"
                    >{{ formatDiscount(row, money.symbol.value) }}</span
                >
            </template>

            <template #cell-course="{ row }">
                <RouterLink
                    v-if="row.course && $can('courses.view')"
                    :to="{ name: 'courses.show', params: { id: row.course.id } }"
                    class="text-brand-500 hover:text-brand-600 dark:text-brand-400"
                >
                    {{ row.course.code }} · {{ row.course.name }}
                </RouterLink>
                <span v-else-if="row.course"
                    >{{ row.course.code }} · {{ row.course.name }}</span
                >
                <span v-else class="text-gray-500 dark:text-gray-400"
                    >All eligible courses</span
                >
            </template>

            <template #cell-validity="{ row }">
                <span class="whitespace-nowrap">{{ formatValidity(row) }}</span>
            </template>

            <template #cell-status="{ row }">
                <PromotionStateBadge :promotion="row" />
            </template>

            <template #cell-usage="{ row }">
                <div class="ml-auto w-24 text-right">
                    <span
                        class="whitespace-nowrap tabular-nums"
                        :title="
                            row.max_uses === null
                                ? `${row.used_count} used · unlimited`
                                : `${row.used_count} of ${row.max_uses} used`
                        "
                        >{{ formatUsage(row) }}</span
                    >
                    <div
                        v-if="usagePercent(row) !== null"
                        class="mt-1 h-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full rounded-full bg-brand-500"
                            :style="{ width: `${usagePercent(row)}%` }"
                        />
                    </div>
                </div>
            </template>

            <template #actions="{ row }">
                <AppDropdown
                    :items="actionsFor(row)"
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

        <PromotionFormDrawer
            v-model:open="drawer.open"
            :promotion="drawer.promotion"
            @saved="table.reload()"
        />
        <PromotionTestModal
            v-model:open="tester.open"
            :initial-code="tester.code"
        />
    </div>
</template>
