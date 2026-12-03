<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import { ApexChart } from './apexChart';
import ChartFrame from './ChartFrame.vue';
import { mergeOptions, useChartTheme, type ChartSeries } from './useChartTheme';

/**
 * <BarChart title="Revenue vs expenses" :series="[{ name: 'Revenue', data }, { name: 'Expenses', data }]" :categories="months" currency />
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
        stacked?: boolean;
        horizontal?: boolean;
        /** Show values on the bars. */
        dataLabels?: boolean;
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
            chart: { type: 'bar', stacked: props.stacked },
            ...(props.colors ? { colors: props.colors } : {}),
            plotOptions: {
                bar: {
                    horizontal: props.horizontal,
                    columnWidth: '45%',
                    barHeight: '60%',
                    borderRadius: 5,
                    borderRadiusApplication: 'end',
                },
            },
            stroke: { show: true, width: 3, colors: ['transparent'] },
            dataLabels: {
                enabled: props.dataLabels,
                formatter: (value: number) => theme.formatAxis(value),
            },
            xaxis: {
                categories: props.categories,
                ...(props.horizontal
                    ? {
                          labels: {
                              formatter: (value: string) =>
                                  theme.formatAxis(Number(value)),
                          },
                      }
                    : {}),
            },
            ...(props.horizontal
                ? {
                      yaxis: {
                          labels: {
                              formatter: (value: string | number) =>
                                  String(value),
                          },
                      },
                  }
                : {}),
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
            type="bar"
            :height="height"
            :options="chartOptions"
            :series="series"
        />
    </ChartFrame>
</template>
