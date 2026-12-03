import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import type { PaginationMeta } from '@/api/types';
import AppPagination from '../AppPagination.vue';

function meta(overrides: Partial<PaginationMeta> = {}): PaginationMeta {
    return {
        current_page: 2,
        per_page: 15,
        total: 42,
        last_page: 3,
        from: 16,
        to: 30,
        ...overrides,
    };
}

describe('AppPagination', () => {
    it('shows the "Showing x–y of z" summary', () => {
        const wrapper = mount(AppPagination, { props: { meta: meta() } });

        expect(wrapper.find('[data-testid="pagination-summary"]').text()).toBe(
            'Showing 16–30 of 42',
        );
    });

    it('marks the current page and emits page changes', async () => {
        const wrapper = mount(AppPagination, { props: { meta: meta() } });

        expect(
            wrapper.find('[data-testid="page-2"]').attributes('aria-current'),
        ).toBe('page');

        await wrapper.find('[data-testid="page-3"]').trigger('click');
        await wrapper.find('[data-testid="page-next"]').trigger('click');
        await wrapper.find('[data-testid="page-prev"]').trigger('click');

        expect(wrapper.emitted('page-change')).toEqual([[3], [3], [1]]);
    });

    it('does not emit for the current page and disables edges', async () => {
        const wrapper = mount(AppPagination, {
            props: { meta: meta({ current_page: 1, from: 1, to: 15 }) },
        });

        await wrapper.find('[data-testid="page-1"]').trigger('click');

        expect(wrapper.emitted('page-change')).toBeUndefined();
        expect(
            wrapper.find('[data-testid="page-prev"]').attributes('disabled'),
        ).toBeDefined();
    });

    it('emits per-page changes', async () => {
        const wrapper = mount(AppPagination, { props: { meta: meta() } });

        await wrapper.find('[data-testid="per-page"]').setValue('50');

        expect(wrapper.emitted('per-page-change')).toEqual([[50]]);
    });

    it('collapses long page ranges with gaps', () => {
        const wrapper = mount(AppPagination, {
            props: {
                meta: meta({
                    current_page: 10,
                    last_page: 20,
                    total: 300,
                    from: 136,
                    to: 150,
                }),
            },
        });

        const pages = wrapper
            .findAll('[data-testid^="page-"]')
            .map((button) => button.attributes('data-testid'));
        expect(pages).toEqual([
            'page-prev',
            'page-1',
            'page-9',
            'page-10',
            'page-11',
            'page-20',
            'page-next',
        ]);
        expect(wrapper.text()).toContain('…');
    });

    it('reports no results for an empty list', () => {
        const wrapper = mount(AppPagination, {
            props: {
                meta: meta({
                    total: 0,
                    last_page: 1,
                    current_page: 1,
                    from: null,
                    to: null,
                }),
            },
        });

        expect(wrapper.text()).toContain('No results');
        expect(wrapper.find('[data-testid="page-next"]').exists()).toBe(false);
    });
});
