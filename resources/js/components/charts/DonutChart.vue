<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import { ApexChart } from './apexChart';
import ChartFrame from './ChartFrame.vue';
import { mergeOptions, useChartTheme } from './useChartTheme';

/**
 * <DonutChart title="Payments by method" :labels="['Cash', 'bKash']" :series="[1200, 800]" currency total-label="Collected" />
 */
const props = withDefaults(
    defineProps<{
        series: number[];
        labels: string[];
        title?: string;
        height?: number | string;
        currency?: boolean;
        valueFormatter?: (value: number) => string;
        colors?: string[];
        loading?: boolean;
        /** Label of the total shown in the centre. */
        totalLabel?: string;
        legendPosition?: 'bottom' | 'right';
        options?: ApexOptions;
    }>(),
    { height: 320, totalLabel: 'Total', legendPosition: 'bottom' },
);

const theme = useChartTheme({
    currency: props.currency,
    valueFormatter: props.valueFormatter,
});

const isEmpty = computed(
    () => props.series.length === 0 || props.series.every((value) => !value),
);

const chartOptions = computed<ApexOptions>(
    () =>
        mergeOptions(theme.baseOptions.value as Record<string, unknown>, {
            chart: { type: 'donut' },
            ...(props.colors ? { colors: props.colors } : {}),
            labels: props.labels,
            stroke: {
                width: 2,
                colors: [theme.isDark.value ? '#101828' : '#ffffff'],
            },
            legend: {
                position: props.legendPosition,
                horizontalAlign: 'center',
            },
            tooltip: {
                y: { formatter: (value: number) => theme.formatValue(value) },
            },
            plotOptions: {
                pie: {
                    donut: {
                        size: '68%',
                        labels: {
                            show: true,
                            value: {
                                formatter: (value: string) =>
                                    theme.formatValue(Number(value)),
                            },
                            total: {
                                show: true,
                                showAlways: true,
                                label: props.totalLabel,
                                formatter: (chart: {
                                    globals: { seriesTotals: number[] };
                                }) =>
                                    theme.formatValue(
                                        chart.globals.seriesTotals.reduce(
                                            (sum, value) => sum + value,
                                            0,
                                        ),
                                    ),
                            },
                        },
                    },
                },
            },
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
            type="donut"
            :height="height"
            :options="chartOptions"
            :series="series"
        />
    </ChartFrame>
</template>
