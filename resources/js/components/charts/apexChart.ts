import { defineAsyncComponent } from 'vue';

/**
 * vue3-apexcharts loaded on demand: ApexCharts (~500 kB) is only downloaded
 * when a page actually renders a chart. Registered globally as <apexchart>
 * in app.ts and used by the chart wrappers in this folder.
 */
export const ApexChart = defineAsyncComponent(() => import('vue3-apexcharts'));

export const CHART_COLORS = [
    '#465fff', // brand-500
    '#0ba5ec', // blue-light-500
    '#12b76a', // success-500
    '#f79009', // warning-500
    '#7a5af8', // theme-purple-500
    '#ee46bc', // theme-pink-500
    '#f04438', // error-500
    '#fb6514', // orange-500
];
