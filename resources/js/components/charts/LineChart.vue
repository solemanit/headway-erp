<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import { ApexChart } from './apexChart';
import ChartFrame from './ChartFrame.vue';
import { mergeOptions, useChartTheme, type ChartSeries } from './useChartTheme';

/**
 * <LineChart title="Enrollments" :series="[{ name: 'Enrollments', data: [...] }]" :categories="months" />
 */
const props = withDefaults(
    defineProps<{
        series: ChartSeries[];
        categories?: Array<string | number>;
        title?: string;
        height?: number | string;
        currency?: boolean;
        valueFormatter?: (value: number) => string;
        colors?: string[];
        loading?: boolean;
        /** Show point markers. */
        markers?: boolean;
        options?: ApexOptions;
    }>(),
    { categories: () => [], height: 310, markers: true },
);

const theme = useChartTheme({
    currency: props.currency,
    valueFormatter: props.valueFormatter,
});

const isEmpty = computed(() =>
    props.series.every((serie) => serie.data.every((value) => value === null)),
);

const chartOptions = computed<ApexOptions>(
    () =>
        mergeOptions(theme.baseOptions.value as Record<string, unknown>, {
            chart: { type: 'line' },
            ...(props.colors ? { colors: props.colors } : {}),
            stroke: { curve: 'smooth', width: 3 },
            markers: {
                size: props.markers ? 4 : 0,
                strokeWidth: 2,
                strokeColors: theme.isDark.value ? '#101828' : '#ffffff',
                hover: { size: 6 },
            },
            xaxis: { categories: props.categories },
            ...(props.options as Record<string, unknown> | undefined),
        }) as ApexOptions,
);
</script>

<template>
    <ChartFrame
        :title="title"
        :height="height"
        :loading="loading"
        :empty="isEmpty"
    >
        <ApexChart
            type="line"
            :height="height"
            :options="chartOptions"
            :series="series"
        />
    </ChartFrame>
</template>
