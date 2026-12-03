import {
    computed,
    onBeforeUnmount,
    reactive,
    ref,
    shallowRef,
    watch,
    type Ref,
} from 'vue';
import {
    useRoute,
    useRouter,
    type LocationQuery,
    type LocationQueryRaw,
} from 'vue-router';
import { isCancelledRequest } from '@/api/http';
import {
    ApiError,
    isApiError,
    type FilterValue,
    type ListParams,
    type Paginated,
    type PaginationMeta,
} from '@/api/types';

export type TableFetcher<T, TExtra extends object = Record<string, unknown>> = (
    params: ListParams,
    options: { signal: AbortSignal },
) => Promise<Paginated<T, TExtra>>;

export interface UseTableOptions {
    defaultSort?: string | null;
    defaultFilters?: Record<string, FilterValue>;
    defaultPerPage?: number;
    /** Keep page/per_page/sort/search/filter[...] in the URL query (default true). */
    syncUrl?: boolean;
    /** Prefix for query keys when several tables share one page, e.g. "pay_". */
    queryPrefix?: string;
    /** Load immediately (default true). */
    immediate?: boolean;
    /** Extra params sent with every request (e.g. `{ include: 'course' }`). */
    extraParams?: () => Record<string, unknown>;
}

export interface TableParams {
    page: number;
    per_page: number;
    sort: string | null;
    search: string;
    filter: Record<string, FilterValue>;
}

/**
 * Reactive table object — use it directly in templates (table.rows,
 * table.loading, table.meta). Do not destructure it (that breaks reactivity).
 */
export interface UseTable<T, TExtra extends object> {
    readonly rows: T[];
    readonly meta: (PaginationMeta & TExtra) | null;
    readonly loading: boolean;
    /** True until the first response (success or error) arrives. */
    readonly initialLoading: boolean;
    readonly error: ApiError | null;
    /** Reactive request state; bind inputs directly (e.g. v-model="table.params.search"). */
    params: TableParams;
    readonly hasActiveFilters: boolean;
    readonly isEmpty: boolean;
    reload: () => Promise<void>;
    setPage: (page: number) => void;
    setPerPage: (perPage: number) => void;
    setSort: (sort: string | null) => void;
    /** Debounced (300 ms) search setter for plain inputs; SearchInput already debounces. */
    setSearch: (term: string) => void;
    setFilter: (key: string, value: FilterValue) => void;
    setFilters: (filters: Record<string, FilterValue>) => void;
    resetFilters: () => void;
}

const SEARCH_DEBOUNCE_MS = 300;

function isEmptyValue(value: FilterValue): boolean {
    return (
        value === null ||
        value === undefined ||
        value === '' ||
        (Array.isArray(value) && value.length === 0)
    );
}

function cleanFilters(
    filters: Record<string, FilterValue>,
): Record<string, FilterValue> {
    const clean: Record<string, FilterValue> = {};
    for (const [filterKey, value] of Object.entries(filters)) {
        if (!isEmptyValue(value)) {
            clean[filterKey] = value;
        }
    }

    return clean;
}

function queryString(value: LocationQuery[string] | undefined): string | null {
    const first = Array.isArray(value) ? value[0] : value;

    return first === null || first === undefined ? null : String(first);
}

function filterToQuery(value: FilterValue): string {
    if (Array.isArray(value)) {
        return value.join(',');
    }
    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }

    return String(value);
}

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Server-side table state: pagination, sorting, search and filters synced to
 * the URL query, with stale requests aborted.
 *
 * const table = useTable((params, { signal }) => listCourses(params, { signal }), {
 *     defaultSort: '-created_at',
 *     defaultFilters: { status: null },
 * });
 */
export function useTable<T, TExtra extends object = Record<string, unknown>>(
    fetcher: TableFetcher<T, TExtra>,
    options: UseTableOptions = {},
): UseTable<T, TExtra> {
    const route = useRoute();
    const router = useRouter();
    const syncUrl = options.syncUrl !== false;
    const prefix = options.queryPrefix ?? '';
    const defaultPerPage = options.defaultPerPage ?? 15;
    const defaultSort = options.defaultSort ?? null;
    const defaultFilters: Record<string, FilterValue> = {
        ...options.defaultFilters,
    };
    const ownPath = route.path;
    const filterPattern = new RegExp(
        `^${escapeRegExp(prefix)}filter\\[(.+)\\]$`,
    );

    const key = (name: string): string => `${prefix}${name}`;

    const rows = shallowRef<T[]>([]) as Ref<T[]>;
    const meta = ref(null) as Ref<(PaginationMeta & TExtra) | null>;
    const loading = ref(false);
    const initialLoading = ref(true);
    const error = ref(null) as Ref<ApiError | null>;

    const params = reactive<TableParams>({
        page: 1,
        per_page: defaultPerPage,
        sort: defaultSort,
        search: '',
        filter: { ...defaultFilters },
    });

    /** While true, search/filter changes do not reset the page (URL restore). */
    let restoring = false;

    /* ---------------- URL <-> params ---------------- */

    function readQuery(query: LocationQuery): void {
        restoring = true;
        const filters: Record<string, FilterValue> = { ...defaultFilters };
        for (const [queryKey, value] of Object.entries(query)) {
            const match = filterPattern.exec(queryKey);
            if (match?.[1]) {
                filters[match[1]] = queryString(value) ?? null;
            }
        }
        params.filter = filters;
        params.search = queryString(query[key('search')]) ?? '';

        const sort = queryString(query[key('sort')]);
        params.sort = sort === null ? defaultSort : sort === '' ? null : sort;

        const page = Number.parseInt(queryString(query[key('page')]) ?? '', 10);
        const perPage = Number.parseInt(
            queryString(query[key('per_page')]) ?? '',
            10,
        );
        params.page = Number.isFinite(page) && page > 0 ? page : 1;
        params.per_page =
            Number.isFinite(perPage) && perPage > 0
                ? Math.min(perPage, 100)
                : defaultPerPage;
        restoring = false;
    }

    function isOwnQueryKey(queryKey: string): boolean {
        return (
            queryKey === key('page') ||
            queryKey === key('per_page') ||
            queryKey === key('sort') ||
            queryKey === key('search') ||
            filterPattern.test(queryKey)
        );
    }

    function buildQuery(): LocationQueryRaw {
        const query: LocationQueryRaw = {};
        // Keep unrelated query keys (tabs, other tables).
        for (const [queryKey, value] of Object.entries(route.query)) {
            if (!isOwnQueryKey(queryKey)) {
                query[queryKey] = value;
            }
        }
        if (params.page > 1) {
            query[key('page')] = String(params.page);
        }
        if (params.per_page !== defaultPerPage) {
            query[key('per_page')] = String(params.per_page);
        }
        if (params.sort && params.sort !== defaultSort) {
            query[key('sort')] = params.sort;
        } else if (!params.sort && defaultSort) {
            query[key('sort')] = '';
        }
        if (params.search.trim() !== '') {
            query[key('search')] = params.search.trim();
        }
        for (const [filterKey, value] of Object.entries(params.filter)) {
            const defaultValue = defaultFilters[filterKey];
            if (
                JSON.stringify(value ?? null) ===
                JSON.stringify(defaultValue ?? null)
            ) {
                continue;
            }
            if (!isEmptyValue(value)) {
                query[key(`filter[${filterKey}]`)] = filterToQuery(value);
            } else if (!isEmptyValue(defaultValue)) {
                // Explicitly cleared a default filter.
                query[key(`filter[${filterKey}]`)] = '';
            }
        }

        return query;
    }

    function requestParams(): ListParams {
        const filter = cleanFilters(params.filter);
        const request: ListParams = {
            ...options.extraParams?.(),
            page: params.page,
            per_page: params.per_page,
        };
        if (params.sort) {
            request.sort = params.sort;
        }
        if (params.search.trim() !== '') {
            request.search = params.search.trim();
        }
        if (Object.keys(filter).length > 0) {
            request.filter = filter;
        }

        return request;
    }

    /* ---------------- Loading ---------------- */

    let controller: AbortController | null = null;
    let lastLoadedKey: string | null = null;

    async function load(force = false): Promise<void> {
        const request = requestParams();
        const requestKey = JSON.stringify(request);
        if (!force && requestKey === lastLoadedKey) {
            return;
        }
        lastLoadedKey = requestKey;

        controller?.abort();
        const current = new AbortController();
        controller = current;
        loading.value = true;
        error.value = null;

        try {
            const response = await fetcher(request, { signal: current.signal });
            if (current.signal.aborted) {
                return;
            }
            rows.value = response.data;
            meta.value = response.meta;

            // Page beyond the end (e.g. after deleting the last row): step back.
            const lastPage = response.meta?.last_page ?? 0;
            if (lastPage > 0 && params.page > lastPage) {
                params.page = lastPage;
            }
        } catch (caught: unknown) {
            if (current.signal.aborted || isCancelledRequest(caught)) {
                return;
            }
            lastLoadedKey = null;
            error.value = isApiError(caught)
                ? caught
                : new ApiError({
                      status: 0,
                      message: 'Unable to load data. Please try again.',
                  });
        } finally {
            if (controller === current) {
                loading.value = false;
                initialLoading.value = false;
                controller = null;
            }
        }
    }

    function reload(): Promise<void> {
        return load(true);
    }

    /* ---------------- Mutators ---------------- */

    function setPage(page: number): void {
        params.page = Math.max(1, Math.floor(page));
    }

    function setPerPage(perPage: number): void {
        params.per_page = Math.min(100, Math.max(1, Math.floor(perPage)));
        params.page = 1;
    }

    function setSort(sort: string | null): void {
        params.sort = sort && sort !== '' ? sort : null;
    }

    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    function setSearch(term: string): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            params.search = term;
        }, SEARCH_DEBOUNCE_MS);
    }

    function setFilter(filterKey: string, value: FilterValue): void {
        params.filter = { ...params.filter, [filterKey]: value };
    }

    function setFilters(filters: Record<string, FilterValue>): void {
        params.filter = { ...params.filter, ...filters };
    }

    function resetFilters(): void {
        params.search = '';
        params.filter = { ...defaultFilters };
    }

    const hasActiveFilters = computed(() => {
        if (params.search.trim() !== '') {
            return true;
        }
        return Object.entries(params.filter).some(([filterKey, value]) => {
            const defaultValue = defaultFilters[filterKey];
            return (
                !isEmptyValue(value) &&
                JSON.stringify(value) !== JSON.stringify(defaultValue ?? null)
            );
        });
    });

    const isEmpty = computed(
        () => !loading.value && !error.value && rows.value.length === 0,
    );

    /* ---------------- Watchers ---------------- */

    if (syncUrl) {
        readQuery(route.query);
    }

    // Changing search or filters returns to the first page.
    watch(
        [() => params.search.trim(), () => JSON.stringify(params.filter)],
        () => {
            if (!restoring) {
                params.page = 1;
            }
        },
        { flush: 'sync' },
    );

    const stateKey = computed(() => JSON.stringify(requestParams()));

    watch(stateKey, () => {
        if (syncUrl) {
            const query = buildQuery();
            if (JSON.stringify(query) !== JSON.stringify(route.query)) {
                void router.replace({ query });
            }
        }
        void load();
    });

    if (syncUrl) {
        // Back/forward navigation or links that change the query restore the state.
        watch(
            () => route.query,
            (query) => {
                if (route.path !== ownPath) {
                    return;
                }
                const current = buildQuery();
                if (JSON.stringify(query) !== JSON.stringify(current)) {
                    readQuery(query);
                }
            },
        );
    }

    if (options.immediate !== false) {
        void load();
    }

    onBeforeUnmount(() => {
        clearTimeout(searchTimer);
        controller?.abort();
    });

    return reactive({
        rows,
        meta,
        loading,
        initialLoading,
        error,
        params,
        hasActiveFilters,
        isEmpty,
        reload,
        setPage,
        setPerPage,
        setSort,
        setSearch,
        setFilter,
        setFilters,
        resetFilters,
    }) as UseTable<T, TExtra>;
}
