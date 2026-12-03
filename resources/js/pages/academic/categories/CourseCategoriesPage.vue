<script setup lang="ts">
import { FolderTree, Pencil, Plus, Trash } from '@lucide/vue';
import { computed, reactive } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { deleteCourseCategory, listCourseCategories } from '@/api/academic';
import CategoryFormDrawer from '@/components/academic/categories/CategoryFormDrawer.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import DataTable from '@/components/ui/DataTable.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { DropdownItem, TableColumn } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import type { CourseCategory } from '@/types/academic';
import { formatDate, pluralize } from '@/utils/format';

const auth = useAuthStore();
const toast = useToast();
const { confirm } = useConfirm();

const table = useTable<CourseCategory>(
    (params, { signal }) => listCourseCategories(params, { signal }),
    { defaultSort: 'name', defaultFilters: { is_active: null } },
);

const columns: TableColumn[] = [
    { key: 'name', label: 'Category', sortable: true },
    {
        key: 'courses_count',
        label: 'Courses',
        sortable: true,
        align: 'right',
        width: '110px',
    },
    { key: 'is_active', label: 'Status', width: '120px' },
    {
        key: 'created_at',
        label: 'Created',
        sortable: true,
        hideBelow: 'md',
        width: '140px',
    },
];

const statusOptions = [
    { value: '1', label: 'Active' },
    { value: '0', label: 'Inactive' },
];

const statusFilter = computed({
    get: () => {
        const value = table.params.filter.is_active;
        return value === null || value === undefined ? null : String(value);
    },
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setFilter(
            'is_active',
            Array.isArray(value) ? null : (value ?? null),
        ),
});

/* ---------------- Drawer ---------------- */

const drawer = reactive<{ open: boolean; category: CourseCategory | null }>({
    open: false,
    category: null,
});

function openCreate(): void {
    drawer.category = null;
    drawer.open = true;
}

function openEdit(category: CourseCategory): void {
    drawer.category = category;
    drawer.open = true;
}

/* ---------------- Actions ---------------- */

async function remove(category: CourseCategory): Promise<void> {
    const count = category.courses_count ?? 0;
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete category?',
        message:
            count > 0
                ? `“${category.name}” still has ${pluralize(count, 'course')}. A category can only be deleted once no course uses it — move the courses to another category first, or deactivate this one instead.`
                : `“${category.name}” will be removed. This cannot be undone from the app.`,
        confirmText: 'Delete category',
        variant: 'danger',
        icon: Trash,
        onConfirm: async () => {
            const response = await deleteCourseCategory(category.id);
            outcome.message = response.message;
        },
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Course category deleted.');
        await table.reload();
    }
}

function actionsFor(category: CourseCategory): DropdownItem[] {
    const items: DropdownItem[] = [];
    if (category.can?.edit ?? auth.can('course_categories.edit')) {
        items.push({
            label: 'Edit',
            icon: Pencil,
            onSelect: () => openEdit(category),
        });
    }
    if (category.can?.delete ?? auth.can('course_categories.delete')) {
        items.push({
            label: 'Delete',
            icon: Trash,
            variant: 'danger',
            separatorBefore: items.length > 0,
            onSelect: () => void remove(category),
        });
    }

    return items;
}

function coursesLink(category: CourseCategory): RouteLocationRaw {
    return {
        name: 'courses.index',
        query: { 'filter[course_category_id]': String(category.id) },
    };
}
</script>

<template>
    <div>
        <PageHeader
            title="Course Categories"
            description="Group courses by subject. Categories organise the course list and its filters."
        >
            <template #actions>
                <AppButton
                    v-can="'course_categories.create'"
                    :icon="Plus"
                    @click="openCreate"
                    >New category</AppButton
                >
            </template>
        </PageHeader>

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search categories…"
                label="Search categories"
            />
            <FilterDropdown
                v-model="statusFilter"
                label="Status"
                :options="statusOptions"
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="FolderTree"
            :empty-title="
                table.hasActiveFilters
                    ? 'No matching categories'
                    : 'No categories yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or clear the filters.'
                    : 'Create a category to start organising your courses.'
            "
            caption="Course categories"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-name="{ row }">
                <div class="min-w-0">
                    <p class="font-medium text-gray-800 dark:text-white/90">
                        {{ row.name }}
                    </p>
                    <p
                        v-if="row.description"
                        class="line-clamp-2 max-w-xl text-theme-xs text-gray-500 dark:text-gray-400"
                    >
                        {{ row.description }}
                    </p>
                </div>
            </template>

            <template #cell-courses_count="{ row }">
                <RouterLink
                    v-if="$can('courses.view') && (row.courses_count ?? 0) > 0"
                    :to="coursesLink(row)"
                    class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400"
                    :aria-label="`View the ${pluralize(row.courses_count ?? 0, 'course')} in ${row.name}`"
                >
                    {{ row.courses_count }}
                </RouterLink>
                <span v-else class="text-gray-500 dark:text-gray-400">{{
                    row.courses_count ?? 0
                }}</span>
            </template>

            <template #cell-is_active="{ row }">
                <StatusBadge
                    :status="row.is_active ? 'active' : 'inactive'"
                    :label="row.is_active ? 'Active' : 'Inactive'"
                />
            </template>

            <template #cell-created_at="{ row }">
                <span class="whitespace-nowrap">{{
                    formatDate(row.created_at)
                }}</span>
            </template>

            <template #actions="{ row }">
                <AppDropdown
                    v-if="actionsFor(row).length > 0"
                    :items="actionsFor(row)"
                    :label="`Actions for ${row.name}`"
                    align="end"
                />
            </template>

            <template #footer>
                <AppPagination
                    :meta="table.meta"
                    :disabled="table.loading"
                    @page-change="table.setPage"
                    @per-page-change="table.setPerPage"
                />
            </template>
        </DataTable>

        <CategoryFormDrawer
            v-model:open="drawer.open"
            :category="drawer.category"
            @saved="table.reload()"
        />
    </div>
</template>
