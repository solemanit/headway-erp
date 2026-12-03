import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi, type Mock } from 'vite-plus/test';
import { defineComponent, h, nextTick } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { ListParams, Paginated } from '@/api/types';
import { useTable, type UseTable } from '../useTable';

interface Row {
    id: number;
}

type Fetcher = (
    params: ListParams,
    signal?: AbortSignal,
) => Promise<Paginated<Row>>;

function page(params: ListParams): Paginated<Row> {
    const current = params.page ?? 1;
    return {
        success: true,
        message: null,
        data: [{ id: current }],
        meta: {
            current_page: current,
            per_page: params.per_page ?? 15,
            total: 40,
            last_page: 3,
            from: 1,
            to: 15,
        },
    };
}

async function setup(
    path: string,
    fetcher: Mock<Fetcher> = vi.fn<Fetcher>((params) =>
        Promise.resolve(page(params)),
    ),
) {
    let table: UseTable<Row, Record<string, unknown>> | null = null;
    const ListPage = defineComponent({
        setup() {
            table = useTable<Row>(
                (params, { signal }) => fetcher(params, signal),
                {
                    defaultSort: '-created_at',
                    defaultFilters: { status: null },
                },
            );
            return () => h('div');
        },
    });
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/courses', component: ListPage }],
    });
    await router.push(path);
    await router.isReady();
    mount(defineComponent({ render: () => h(RouterView) }), {
        global: { plugins: [router] },
    });
    await flushPromises();

    return {
        table: table as unknown as UseTable<Row, Record<string, unknown>>,
        router,
        fetcher,
    };
}

describe('useTable', () => {
    it('reads page, sort, search and filters from the URL', async () => {
        const { table, fetcher } = await setup(
            '/courses?page=2&sort=name&search=web&filter[status]=active',
        );

        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(fetcher.mock.calls[0]?.[0]).toEqual({
            page: 2,
            per_page: 15,
            sort: 'name',
            search: 'web',
            filter: { status: 'active' },
        });
        expect(table.rows).toEqual([{ id: 2 }]);
        expect(table.meta?.total).toBe(40);
        expect(table.hasActiveFilters).toBe(true);
    });

    it('resets to page 1 when a filter changes and writes the URL', async () => {
        const { table, router, fetcher } = await setup('/courses?page=3');

        table.setFilter('status', 'inactive');
        await nextTick();
        await flushPromises();

        expect(table.params.page).toBe(1);
        expect(fetcher.mock.calls.at(-1)?.[0]).toMatchObject({
            page: 1,
            filter: { status: 'inactive' },
        });
        expect(router.currentRoute.value.query).toEqual({
            'filter[status]': 'inactive',
        });
    });

    it('keeps the default sort out of the URL and records page changes', async () => {
        const { table, router } = await setup('/courses');

        table.setPage(2);
        await nextTick();
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ page: '2' });
        expect(table.params.sort).toBe('-created_at');
    });

    it('aborts the previous request when a new one starts', async () => {
        const signals: AbortSignal[] = [];
        const fetcher = vi.fn<Fetcher>((params, signal) => {
            if (signal) {
                signals.push(signal);
            }
            return new Promise<Paginated<Row>>((resolve) =>
                setTimeout(() => resolve(page(params)), 5),
            );
        });
        const { table } = await setup('/courses', fetcher);

        table.setPage(2);
        await nextTick();
        table.setPage(3);
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 20));
        await flushPromises();

        expect(signals.at(-2)?.aborted).toBe(true);
        expect(table.rows).toEqual([{ id: 3 }]);
        expect(table.loading).toBe(false);
    });
});
