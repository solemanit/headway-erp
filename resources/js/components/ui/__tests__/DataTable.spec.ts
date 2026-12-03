import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import DataTable from '../DataTable.vue';
import type { TableColumn } from '../types';

interface Row {
    id: number;
    name: string;
    status: string;
    course: { code: string };
    fee: string;
}

const columns: TableColumn[] = [
    { key: 'name', label: 'Name', sortable: true },
    {
        key: 'course.code',
        label: 'Course',
        sortKey: 'course_code',
        sortable: true,
    },
    { key: 'status', label: 'Status' },
    { key: 'fee', label: 'Fee', align: 'right', hideBelow: 'md' },
];

const rows: Row[] = [
    {
        id: 1,
        name: 'Rahim',
        status: 'active',
        course: { code: 'WD-101' },
        fee: '1250.00',
    },
    {
        id: 2,
        name: 'Karim',
        status: 'suspended',
        course: { code: 'GD-201' },
        fee: '900.00',
    },
];

describe('DataTable', () => {
    it('renders headers and rows, including dot-path values', () => {
        const wrapper = mount(DataTable, { props: { columns, rows } });

        const headers = wrapper.findAll('thead th').map((th) => th.text());
        expect(headers).toEqual(['Name', 'Course', 'Status', 'Fee']);
        const bodyRows = wrapper.findAll('[data-testid="data-row"]');
        expect(bodyRows).toHaveLength(2);
        expect(bodyRows[0]?.text()).toContain('Rahim');
        expect(bodyRows[0]?.text()).toContain('WD-101');
        expect(wrapper.find('td.text-right').classes()).toContain(
            'md:table-cell',
        );
    });

    it('shows skeleton rows while loading the first page', () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows: [], loading: true, skeletonRows: 4 },
        });

        expect(wrapper.findAll('[data-testid="skeleton-row"]')).toHaveLength(4);
        expect(wrapper.find('table').attributes('aria-busy')).toBe('true');
        expect(wrapper.text()).not.toContain('No records found');
    });

    it('keeps rows visible while reloading', () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows, loading: true },
        });

        expect(wrapper.findAll('[data-testid="skeleton-row"]')).toHaveLength(0);
        expect(wrapper.findAll('[data-testid="data-row"]')).toHaveLength(2);
        expect(wrapper.find('[role="progressbar"]').exists()).toBe(true);
    });

    it('shows the empty state', () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows: [], emptyTitle: 'No students yet' },
        });

        expect(wrapper.text()).toContain('No students yet');
    });

    it('shows an error state with retry', async () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows: [], error: 'Server error.' },
        });

        expect(wrapper.text()).toContain('Unable to load data');
        const retry = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Retry');
        await retry?.trigger('click');
        expect(wrapper.emitted('retry')).toHaveLength(1);
    });

    it('cycles sorting asc → desc → none and sets aria-sort', async () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows, sort: null },
        });

        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(wrapper.emitted('update:sort')?.[0]).toEqual(['name']);
        expect(wrapper.emitted('sort')?.[0]).toEqual(['name']);

        await wrapper.setProps({ sort: 'name' });
        expect(wrapper.findAll('thead th')[0]?.attributes('aria-sort')).toBe(
            'ascending',
        );
        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(wrapper.emitted('update:sort')?.[1]).toEqual(['-name']);

        await wrapper.setProps({ sort: '-name' });
        expect(wrapper.findAll('thead th')[0]?.attributes('aria-sort')).toBe(
            'descending',
        );
        await wrapper.find('[data-testid="sort-name"]').trigger('click');
        expect(wrapper.emitted('update:sort')?.[2]).toEqual([null]);
    });

    it('uses sortKey when provided and leaves unsortable headers alone', async () => {
        const wrapper = mount(DataTable, { props: { columns, rows } });

        await wrapper.find('[data-testid="sort-course.code"]').trigger('click');
        expect(wrapper.emitted('sort')?.[0]).toEqual(['course_code']);
        expect(
            wrapper.findAll('thead th')[2]?.attributes('aria-sort'),
        ).toBeUndefined();
    });

    it('renders cell, header and actions slots', () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows },
            slots: {
                'cell-status': `<template #cell-status="{ row, value }"><span class="badge">{{ value }}:{{ row.id }}</span></template>`,
                'header-fee': `<template #header-fee="{ column }"><em>{{ column.label }} (৳)</em></template>`,
                actions: `<template #actions="{ row }"><button class="edit">Edit {{ row.name }}</button></template>`,
            },
        });

        expect(wrapper.findAll('.badge').map((badge) => badge.text())).toEqual([
            'active:1',
            'suspended:2',
        ]);
        expect(wrapper.find('thead em').text()).toBe('Fee (৳)');
        expect(
            wrapper.findAll('button.edit').map((button) => button.text()),
        ).toEqual(['Edit Rahim', 'Edit Karim']);
        expect(wrapper.findAll('thead th')).toHaveLength(5);
    });

    it('emits row-click for clickable rows but not for clicks on controls', async () => {
        const wrapper = mount(DataTable, {
            props: { columns, rows, clickableRows: true },
            slots: {
                actions: `<template #actions><button class="inner">Go</button></template>`,
            },
        });

        await wrapper.findAll('[data-testid="data-row"]')[1]?.trigger('click');
        expect(wrapper.emitted('row-click')?.[0]?.[0]).toMatchObject({ id: 2 });

        await wrapper.find('button.inner').trigger('click');
        expect(wrapper.emitted('row-click')).toHaveLength(1);
    });
});
