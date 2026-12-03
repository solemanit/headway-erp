<script setup lang="ts">
import { ArrowRight, TicketPercent } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { listPromotions } from '@/api/academic';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import type { TableColumn } from '@/components/ui/types';
import { useMoney } from '@/composables/useMoney';
import type { Course, Promotion } from '@/types/academic';
import { pluralize } from '@/utils/format';
import { academicErrorMessage } from '../errors';
import {
    formatDiscount,
    formatUsage,
    formatValidity,
} from '../promotions/promotionState';
import PromotionStateBadge from '../promotions/PromotionStateBadge.vue';

/** Promotion codes created for this course (GET /promotions?filter[course_id]=). */
const props = defineProps<{
    course: Pick<Course, 'id' | 'is_discount_eligible'>;
}>();

const LIMIT = 25;

const money = useMoney();

const rows = shallowRef<Promotion[]>([]);
const total = ref(0);
const loading = ref(false);
const loadError = ref<string | null>(null);
let controller: AbortController | null = null;

async function load(): Promise<void> {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true;
    loadError.value = null;
    try {
        const response = await listPromotions(
            {
                per_page: LIMIT,
                sort: '-created_at',
                filter: { course_id: props.course.id },
            },
            { signal: current.signal },
        );
        if (!current.signal.aborted) {
            rows.value = response.data;
            total.value = response.meta.total;
        }
    } catch (error: unknown) {
        if (!current.signal.aborted) {
            loadError.value = academicErrorMessage(
                error,
                'The promotions could not be loaded.',
            );
        }
    } finally {
        if (controller === current) {
            loading.value = false;
            controller = null;
        }
    }
}

watch(
    () => props.course.id,
    () => {
        void load();
    },
    { immediate: true },
);

onBeforeUnmount(() => controller?.abort());

const columns: TableColumn[] = [
    { key: 'code', label: 'Promotion' },
    { key: 'discount_value', label: 'Discount', align: 'right' },
    { key: 'validity', label: 'Validity', hideBelow: 'md' },
    { key: 'status', label: 'State' },
    { key: 'usage', label: 'Usage', align: 'right', hideBelow: 'sm' },
];

const manageLink = computed<RouteLocationRaw>(() => ({
    path: '/promotions',
    query: { 'filter[course_id]': String(props.course.id) },
}));
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2
                    class="text-lg font-semibold text-gray-800 dark:text-white/90"
                >
                    Promotions
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Codes created for this course
                    <template v-if="total > rows.length"
                        >(latest {{ rows.length }} of
                        {{ pluralize(total, 'code') }})</template
                    >. Codes for all eligible courses are listed on the
                    Promotions page.
                </p>
            </div>
            <AppButton
                variant="outline"
                :icon-right="ArrowRight"
                :to="manageLink"
                >Manage promotions</AppButton
            >
        </div>

        <AppAlert
            v-if="!course.is_discount_eligible"
            variant="warning"
            title="Not eligible for discounts"
        >
            This course is not discount-eligible, so promotion codes are
            refused when students enroll in it.
        </AppAlert>

        <DataTable
            :columns="columns"
            :rows="rows"
            :loading="loading"
            :error="loadError"
            :skeleton-rows="3"
            :empty-icon="TicketPercent"
            empty-title="No course-specific promotions"
            empty-description="Promotion codes that target only this course will appear here."
            caption="Promotions for this course"
            @retry="load"
        >
            <template #cell-code="{ row }">
                <p
                    class="font-mono text-sm font-semibold tracking-wide text-gray-800 dark:text-white/90"
                >
                    {{ row.code }}
                </p>
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    {{ row.name }}
                </p>
            </template>
            <template #cell-discount_value="{ row }">
                <span class="font-medium whitespace-nowrap">{{
                    formatDiscount(row, money.symbol.value)
                }}</span>
            </template>
            <template #cell-validity="{ row }">
                <span class="whitespace-nowrap">{{ formatValidity(row) }}</span>
            </template>
            <template #cell-status="{ row }">
                <PromotionStateBadge :promotion="row" />
            </template>
            <template #cell-usage="{ row }">
                <span class="tabular-nums">{{ formatUsage(row) }}</span>
            </template>
        </DataTable>
    </div>
</template>
