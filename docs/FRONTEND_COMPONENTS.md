# Frontend Component & Composable Reference

Everything below lives in `resources/js`. Import UI components from `@/components/ui` (barrel) or the individual `.vue` files. Read the component source when in doubt — this is a summary.

## Form components
Common props for `FormInput`, `FormSelect`, `FormTextarea`, `FormDate`, `FormMoney`: `label`, `error?: string | string[]`, `hint`, `required`, `disabled`, `id` (auto), `name`, `hideLabel`, `class`, `v-model`.

- **FormInput** — `type` (text|email|password|number|tel|url|search|time), `placeholder`, `readonly`, `autocomplete`, `inputmode`, `maxlength`, `min`, `max`, `step`, `icon` (lucide component), `revealable` (default true for password), `size` (sm|md), `inputClass`, `autofocus`. `type="number"` emits `number | null`. Emits `blur`, `focus`, `enter`. Slots `prefix`, `suffix`. Exposes `focus()`, `select()`.
- **FormSelect** — `options: {value,label}[]` or API options `{id,label}[]`, `placeholder`, `searchable`, `remote`, `multiple`, `clearable`, `loading`, `emptyText`, `initialLabel`, `searchDebounce` (300), `size`. Model `string | number | null` (array when `multiple`). Emits `search(term)` (debounced when `remote`), `select(originalOption | null)`.
- **FormMoney** — model is a 2-decimal string (`"1250.00"`) or null; shows currency symbol; `allowNegative`.
- **FormTextarea**, **FormCheckbox**, **FormSwitch**, **FormDate** (`Y-m-d` string model), **FormField** (label/error wrapper for custom controls).
- **SearchInput** — debounced `v-model` (300 ms). **FilterDropdown** — option filter. **FilterBar** — `showReset`, emits `reset`, slot `actions`.
- **DateRangePicker** — model `{from: 'Y-m-d'|null, to: 'Y-m-d'|null}`; props `label`, `placeholder`, `presets` (today, yesterday, last 7/30 days, this/last week, this/last month, this quarter, this/last year, this/last fiscal year), `fiscalYearStartMonth` (7), `weekStartsOn` (6 = Saturday), `min`, `max`, `error`, `clearable`, `align`. Emits `change(range)`.
- **FileUploader** — `accept` (".pdf,.docx,image/*"), `maxSizeMb`, `multiple`, `maxFiles`, `label`, `hint`, `disabled`, `required`, `progress` (0–100|null), `uploading`, `error`, `id`. Model `File[]`. Emits `rejected(RejectedFile[])`, `added(File[])`. Exposes `browse()`.

## Data display
- **DataTable<T>** — props `columns: {key,label,sortable?,sortKey?,align?,class?,headerClass?,width?,hideBelow?: 'sm'|'md'|'lg'|'xl'}[]`, `rows`, `loading`, `rowKey` ('id' | fn), `selectable`, `skeletonRows` (5), `emptyTitle`, `emptyDescription`, `emptyIcon`, `error` (shows Retry), `stickyHeader`, `maxHeight`, `clickableRows`, `dense`, `bordered` (true), `caption`, `actionsLabel`. Models `v-model:sort` ('name' | '-name' | null; click cycles asc → desc → none), `v-model:selected`. Emits `sort`, `row-click(row, index)`, `retry`. Slots `cell-{key}` `{row, value, index}`, `header-{key}` `{column}`, `actions` `{row, index}`, `empty`, `bulk-actions` `{selected, clear}`, `footer` (put AppPagination here).
- **AppPagination** — `meta`, `perPageOptions` ([10,15,25,50,100]), `showPerPage`, `disabled`, `siblings`. Emits `page-change(n)`, `per-page-change(n)`.
- **StatusBadge** — `status`, `label`, `tone`, `size`, `dot` (maps every status in ARCHITECTURE §6.4).
- **StatisticsCard** — `title`, `value`, `icon`, `trend` (number | `{value, direction, label, invert}`), `description`, `loading`, `tone`, `to`; slots `aside`, default.
- **ReportCard**, **AppCard**, **DescriptionList**, **EmptyState**, **SkeletonBlock**, **AppAlert**, **AppAvatar**, **AppBadge**, **AppSpinner**, **AppTooltip**.
- **PageHeader** — `title`, `description`, `breadcrumbs` (defaults from route; `[]` hides), `backTo`, `backLabel`; slots `actions`, `meta`, default.
- **ExportMenu** — `url`, `params`, `permission`, `filename`, `formats` (downloads xlsx/pdf from an export endpoint).

## Overlays & navigation
- **AppModal** — `v-model:open`, `title`, `description`, `size` (sm|md|lg|xl|2xl|full), `closable`, `persistent`, `hideHeader`, `bodyClass`; emits `close`; slots default, `footer`, `header`.
- **AppDrawer** — `v-model:open`, `title`, `description`, `side` (right|left), `size` (sm|md|lg|xl), `closable`, `persistent`, `bodyClass`; slots default, `footer`. Pattern: `<form id="x">` in body + `<AppButton type="submit" form="x">` in footer.
- **ConfirmationModal** — global; use `useConfirm()`.
- **AppTabs** — `v-model`, `tabs: {value,label,icon?,badge?}[]`, `syncQuery`; one slot per tab value.
- **AppDropdown** — `items: {label, icon, to, onSelect, variant: 'danger', permission, separatorBefore}[]` (permission-filtered).
- **AppButton** — `variant` (primary|secondary|outline|danger|ghost|success), `size` (sm|md|lg), `loading`, `icon`, `iconRight`, `to`, `href`, `block`, `ariaLabel` (required for icon-only).

## Charts (`@/components/charts`)
`AreaChart`, `BarChart`, `LineChart`, `DonutChart` — ApexCharts wrappers (lazy-loaded, dark-mode aware, optional currency tooltips). Read the component props.

## Composables
- `useTable<T, TExtra>(fetcher: (params, {signal}) => Promise<Paginated<T, TExtra>>, {defaultSort, defaultFilters, defaultPerPage, syncUrl = true, queryPrefix, immediate, extraParams})` → **reactive** `{rows, meta, loading, initialLoading, error, params{page, per_page, sort, search, filter}, hasActiveFilters, isEmpty, reload(), setPage, setPerPage, setSort, setSearch (debounced), setFilter, setFilters, resetFilters}`.
- `useForm(initial, {clearErrorsOnChange, focusFirstError})` → **reactive** `{data, errors, processing, recentlySuccessful, isDirty, hasErrors, error(field), submit(fn, {onSuccess, onError, onFinish, successMessage, errorMessage, resetOnSuccess}), reset(...fields), setErrors, clearErrors, setDefaults}`; `submit` resolves to the result or `undefined` on API error (422 mapped to fields, double submit blocked).
- `useConfirm()` → `confirm({title, message, confirmText, cancelText, variant, icon, onConfirm?}): Promise<boolean>`; `prompt({..., inputLabel, inputType: 'text'|'password'|'textarea', required, minLength, maxLength, errorField, onConfirm?(value)}): Promise<string|null>` (use prompt for "reason" inputs: cancel/void/reject).
- `useToast()` → `success, error, warning, info, message, loading, promise, dismiss`.
- `useMoney()` → `format(value)` ("৳ 1,250.00"), `formatPlain`, `normalize`, `symbol`, `code`.
- `useAsync(fn)` → refs `{data, error, loading, execute, reload}`.
- `usePermission()` → `can, canAll, hasRole, isSuperAdmin`; templates also have `$can()` and `v-can`.

## API helpers (`@/api/http`)
`get<T>(url, params?, config?)`, `getPaginated<T, X>`, `post<T>`, `put`, `patch`, `del`, `postForm<T>(url, FormData | object, {spoofMethod?: 'PUT'|'PATCH', onUploadProgress})`, `getBlob`, `toFormData`, `ensureCsrfCookie`. Config flags: `silent`, `skipAuthRedirect`. All return the API envelope (`ApiResponse<T>` / `Paginated<T>` from `@/api/types`).
Downloads (`@/utils/download`): `downloadFile(url, params, fallbackName)`, `openPdf(url, params)`, `printPdf(url, params)`.
Formatting (`@/utils/format`): money, dates (`01 Dec 2026`), datetime (Asia/Dhaka), relative time, numbers, humanized labels.
