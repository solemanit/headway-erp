<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight, Minus } from '@lucide/vue';
import { computed, type Component } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import { cn } from '@/utils/cn';
import { formatNumber } from '@/utils/format';
import SkeletonBlock from './SkeletonBlock.vue';
import type { StatisticsTrend, StatusTone } from './types';
import { TONE_ICON } from './variants';

/**
 * KPI tile (TailAdmin metric card).
 * <StatisticsCard title="Total collected" :value="money.format(stats.collected)" :icon="Banknote"
 *                 :trend="{ value: 12.4, direction: 'up', label: 'vs last month' }" :loading="loading" />
 */
const props = withDefaults(
    defineProps<{
        title: string;
        value: string | number | null | undefined;
        icon?: Component;
        /** A number is shown as a percentage change; direction is derived from its sign. */
        trend?: StatisticsTrend | number | null;
        description?: string;
        loading?: boolean;
        tone?: StatusTone;
        /** Makes the whole card a link. */
        to?: RouteLocationRaw;
        class?: string;
    }>(),
    { tone: 'brand' },
);

const displayValue = computed(() => {
    if (
        props.value === null ||
        props.value === undefined ||
        props.value === ''
    ) {
        return '—';
    }
    return typeof props.value === 'number'
        ? formatNumber(props.value)
        : props.value;
});

const normalizedTrend = computed<StatisticsTrend | null>(() => {
    if (props.trend === null || props.trend === undefined) {
        return null;
    }
    if (typeof props.trend === 'number') {
        return {
            value: props.trend,
            direction:
                props.trend > 0 ? 'up' : props.trend < 0 ? 'down' : 'neutral',
        };
    }
    return props.trend;
});

const trendText = computed(() => {
    const trend = normalizedTrend.value;
    if (!trend) {
        return '';
    }
    if (typeof trend.value === 'number') {
        return `${formatNumber(Math.abs(trend.value), { decimals: 1 })}%`;
    }
    return trend.value;
});

const trendTone = computed(() => {
    const trend = normalizedTrend.value;
    if (!trend || trend.direction === 'neutral' || !trend.direction) {
        return 'bg-gray-100 text-gray-700 dark:bg-white/5 dark:text-white/80';
    }
    const good = trend.direction === 'up' ? !trend.invert : !!trend.invert;
    return good
        ? 'bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500'
        : 'bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-500';
});

const trendIcon = computed(() => {
    const direction = normalizedTrend.value?.direction;
    return direction === 'up'
        ? ArrowUpRight
        : direction === 'down'
          ? ArrowDownRight
          : Minus;
});
</script>

<template>
    <component
        :is="to ? RouterLink : 'div'"
        :to="to"
        :class="
            cn(
                'block rounded-2xl border border-gray-200 bg-white p-5 md:p-6 dark:border-gray-800 dark:bg-white/[0.03]',
                to &&
                    'transition-shadow hover:shadow-theme-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500',
                props.class,
            )
        "
        :aria-busy="loading ? 'true' : undefined"
    >
        <div class="flex items-start justify-between gap-4">
            <span
                v-if="icon"
                :class="
                    cn(
                        'flex size-12 shrink-0 items-center justify-center rounded-xl',
                        TONE_ICON[tone],
                    )
                "
                aria-hidden="true"
            >
                <component :is="icon" class="size-6" />
            </span>
            <slot name="aside" />
        </div>

        <div
            :class="cn('flex items-end justify-between gap-3', icon && 'mt-5')"
        >
            <div class="min-w-0">
                <span class="text-sm text-gray-500 dark:text-gray-400">{{
                    title
                }}</span>
                <SkeletonBlock v-if="loading" class="mt-2 h-7 w-28" />
                <h4
                    v-else
                    class="mt-2 truncate text-2xl font-bold text-gray-800 dark:text-white/90"
                >
                    {{ displayValue }}
                </h4>
            </div>
            <span
                v-if="normalizedTrend && !loading"
                :class="
                    cn(
                        'inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-theme-xs font-medium',
                        trendTone,
                    )
                "
            >
                <component
                    :is="trendIcon"
                    class="size-3.5"
                    aria-hidden="true"
                />
                {{ trendText }}
                <span class="sr-only">{{
                    normalizedTrend.direction === 'down'
                        ? 'decrease'
                        : normalizedTrend.direction === 'up'
                          ? 'increase'
                          : 'no change'
                }}</span>
            </span>
        </div>
        <p
            v-if="description || normalizedTrend?.label"
            class="mt-2 text-theme-xs text-gray-500 dark:text-gray-400"
        >
            {{ description ?? normalizedTrend?.label }}
        </p>
        <slot />
    </component>
</template>
