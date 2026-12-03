<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import { ApexChart } from './apexChart';
import ChartFrame from './ChartFrame.vue';
import { mergeOptions, useChartTheme, type ChartSeries } from './useChartTheme';

/**
 * <AreaChart title="Monthly collections" :series="[{ name: 'Collected', data: [...] }]" :categories="months" currency />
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
        /** Extra ApexCharts options (deep-merged). */
        options?: ApexOptions;
    }>(),
    { categories: () => [], height: 310 },
);

const theme = useChartTheme({
    currency: props.currency,
    valueFormatter: props.valueFormatter,
});

const isEmpty = computed(() =>
    props.series.every((serie) =>
        serie.data.every((value) => value === null || value === 0),
    ),
);

const chartOptions = computed<ApexOptions>(
    () =>
        mergeOptions(theme.baseOptions.value as Record<string, unknown>, {
            chart: { type: 'area' },
            ...(props.colors ? { colors: props.colors } : {}),
            stroke: { curve: 'smooth', width: 2 },
            fill: {
                type: 'gradient',
                gradient: {
                    opacityFrom: 0.45,
                    opacityTo: 0,
                    stops: [0, 90, 100],
                },
            },
            markers: { size: 0, hover: { size: 5 } },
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
            type="area"
            :height="height"
            :options="chartOptions"
            :series="series"
        />
    </ChartFrame>
</template>
