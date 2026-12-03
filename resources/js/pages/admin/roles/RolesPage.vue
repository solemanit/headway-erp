<script setup lang="ts">
import {
    ArrowRight,
    KeyRound,
    LockKeyhole,
    Pencil,
    Plus,
    RotateCcw,
    ShieldCheck,
    ShieldPlus,
    Trash,
    Users,
} from '@lucide/vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { deleteRole, fetchPermissionMatrix, listRoles } from '@/api/admin';
import { confirmAction } from '@/components/admin/errors';
import { matrixPermissionNames } from '@/components/admin/roles/permissionMatrix';
import RoleNameModal from '@/components/admin/roles/RoleNameModal.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppPagination from '@/components/ui/AppPagination.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import FilterDropdown from '@/components/ui/FilterDropdown.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import type { DropdownItem } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useTable } from '@/composables/useTable';
import { useToast } from '@/composables/useToast';
import type { Role } from '@/types/admin';
import { cn } from '@/utils/cn';
import { formatNumber, pluralize } from '@/utils/format';

const router = useRouter();
const toast = useToast();
const { confirm } = useConfirm();

const table = useTable<Role>(
    (params, { signal }) => listRoles(params, { signal }),
    { defaultSort: 'name', defaultPerPage: 50 },
);

const sortOptions = [
    { value: 'name', label: 'Name (A–Z)' },
    { value: '-users_count', label: 'Most users' },
    { value: '-permissions_count', label: 'Most permissions' },
    { value: '-created_at', label: 'Newest first' },
];

const sortModel = computed({
    get: () => table.params.sort ?? 'name',
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setSort(typeof value === 'string' ? value : 'name'),
});

/** Total number of permissions (for the coverage bar); optional. */
const totalPermissions = ref<number | null>(null);

onMounted(() => {
    fetchPermissionMatrix()
        .then((response) => {
            totalPermissions.value = matrixPermissionNames(
                response.data,
            ).length;
        })
        .catch(() => {
            // Coverage bars are decorative; counts still show.
        });
});

/* ---------------- Create / rename / delete ---------------- */

const nameModal = reactive<{ open: boolean; role: Role | null }>({
    open: false,
    role: null,
});

function openCreate(): void {
    nameModal.role = null;
    nameModal.open = true;
}

function openRename(role: Role): void {
    nameModal.role = role;
    nameModal.open = true;
}

async function onNameSaved(role: Role, created: boolean): Promise<void> {
    if (created) {
        await router.push({
            name: 'admin.roles.show',
            params: { id: role.id },
        });
        return;
    }
    await table.reload();
}

async function remove(role: Role): Promise<void> {
    const outcome: { message: string | null } = { message: null };
    const users = role.users_count ?? 0;
    const confirmed = await confirm({
        title: `Delete the “${role.name}” role?`,
        message:
            users > 0
                ? `${pluralize(users, 'user')} still ${users === 1 ? 'has' : 'have'} this role. Reassign them first — the role cannot be deleted while it is in use.`
                : 'The role and its permission set will be removed. This cannot be undone.',
        confirmText: 'Delete role',
        variant: 'danger',
        icon: Trash,
        onConfirm: confirmAction(async () => {
            const response = await deleteRole(role.id);
            outcome.message = response.message;
        }),
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'Role deleted.');
        await table.reload();
    }
}

function actionsFor(role: Role): DropdownItem[] {
    const items: DropdownItem[] = [
        {
            label: role.can?.manage_permissions
                ? 'Edit permissions'
                : 'View permissions',
            icon: KeyRound,
            to: { name: 'admin.roles.show', params: { id: role.id } },
        },
    ];
    if (role.can?.edit) {
        items.push({
            label: 'Rename',
            icon: Pencil,
            onSelect: () => openRename(role),
        });
    }
    if (role.can?.delete) {
        items.push({
            label: 'Delete',
            icon: Trash,
            variant: 'danger',
            separatorBefore: true,
            onSelect: () => void remove(role),
        });
    }
    return items;
}

/* ---------------- Display helpers ---------------- */

function coverage(role: Role): number | null {
    if (role.is_super_admin) {
        return 100;
    }
    if (!totalPermissions.value || role.permissions_count === undefined) {
        return null;
    }
    return Math.min(
        100,
        Math.round((role.permissions_count / totalPermissions.value) * 100),
    );
}

function usersLink(role: Role) {
    return { name: 'admin.users.index', query: { 'filter[role]': role.name } };
}

const isFiltering = computed(() => table.params.search.trim() !== '');
</script>

<template>
    <div>
        <PageHeader
            title="Roles & Permissions"
            description="Roles bundle permissions. Assign them to users to control what each person can see and do."
        >
            <template #actions>
                <AppButton
                    v-can="'roles.create'"
                    :icon="Plus"
                    @click="openCreate"
                    >New role</AppButton
                >
            </template>
        </PageHeader>

        <FilterBar>
            <SearchInput
                v-model="table.params.search"
                placeholder="Search roles…"
                label="Search roles"
            />
            <FilterDropdown
                v-model="sortModel"
                label="Sort"
                :options="sortOptions"
                all-label="Name (A–Z)"
            />
        </FilterBar>

        <!-- Loading -->
        <div
            v-if="table.initialLoading && table.loading"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
            aria-busy="true"
            aria-label="Loading roles"
        >
            <div
                v-for="index in 6"
                :key="index"
                class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <div class="flex items-center gap-3">
                    <SkeletonBlock rounded="xl" class="size-11" />
                    <div class="flex-1 space-y-2">
                        <SkeletonBlock class="h-4 w-2/3" />
                        <SkeletonBlock class="h-3 w-1/3" />
                    </div>
                </div>
                <div class="mt-5 grid grid-cols-2 gap-3">
                    <SkeletonBlock rounded="xl" class="h-16" />
                    <SkeletonBlock rounded="xl" class="h-16" />
                </div>
                <SkeletonBlock class="mt-5 h-10" rounded="lg" />
            </div>
        </div>

        <!-- Error -->
        <div
            v-else-if="table.error"
            class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        >
            <EmptyState
                title="Unable to load roles"
                :description="table.error.message"
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="RotateCcw"
                    @click="table.reload()"
                    >Retry</AppButton
                >
            </EmptyState>
        </div>

        <!-- Empty -->
        <div
            v-else-if="table.rows.length === 0"
            class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        >
            <EmptyState
                :icon="ShieldCheck"
                :title="isFiltering ? 'No matching roles' : 'No roles yet'"
                :description="
                    isFiltering
                        ? 'Try a different search term.'
                        : 'Create a role and choose its permissions.'
                "
            >
                <AppButton
                    v-if="isFiltering"
                    variant="outline"
                    size="sm"
                    @click="table.resetFilters()"
                    >Clear search</AppButton
                >
                <AppButton
                    v-else-if="$can('roles.create')"
                    size="sm"
                    :icon="ShieldPlus"
                    @click="openCreate"
                    >New role</AppButton
                >
            </EmptyState>
        </div>

        <!-- Cards -->
        <template v-else>
            <ul
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3"
                :class="table.loading && 'opacity-60 transition-opacity'"
                :aria-busy="table.loading ? 'true' : 'false'"
            >
                <li
                    v-for="role in table.rows"
                    :key="role.id"
                    class="flex flex-col rounded-2xl border border-gray-200 bg-white p-5 transition-shadow hover:shadow-theme-md dark:border-gray-800 dark:bg-white/[0.03]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                :class="
                                    cn(
                                        'flex size-11 shrink-0 items-center justify-center rounded-xl',
                                        role.is_super_admin
                                            ? 'bg-brand-500 text-white'
                                            : role.is_system
                                              ? 'bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400'
                                              : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
                                    )
                                "
                                aria-hidden="true"
                            >
                                <ShieldCheck class="size-5" />
                            </span>
                            <div class="min-w-0">
                                <h2
                                    class="truncate text-base font-semibold text-gray-800 dark:text-white/90"
                                >
                                    <RouterLink
                                        :to="{
                                            name: 'admin.roles.show',
                                            params: { id: role.id },
                                        }"
                                        class="rounded hover:text-brand-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500"
                                    >
                                        {{ role.name }}
                                    </RouterLink>
                                </h2>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    <AppBadge
                                        v-if="role.is_super_admin"
                                        tone="brand"
                                        :icon="LockKeyhole"
                                        >Super Admin</AppBadge
                                    >
                                    <AppBadge v-if="role.is_system" tone="gray"
                                        >System role</AppBadge
                                    >
                                    <AppBadge v-else tone="info"
                                        >Custom role</AppBadge
                                    >
                                </div>
                            </div>
                        </div>
                        <AppDropdown
                            :items="actionsFor(role)"
                            :label="`Actions for ${role.name}`"
                        />
                    </div>

                    <dl class="mt-5 grid grid-cols-2 gap-3">
                        <div
                            class="rounded-xl bg-gray-50 px-4 py-3 dark:bg-white/[0.03]"
                        >
                            <dt
                                class="flex items-center gap-1.5 text-theme-xs text-gray-500 dark:text-gray-400"
                            >
                                <Users class="size-3.5" aria-hidden="true" />
                                Users
                            </dt>
                            <dd
                                class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            >
                                <RouterLink
                                    v-if="
                                        $can('users.view') &&
                                        (role.users_count ?? 0) > 0
                                    "
                                    :to="usersLink(role)"
                                    class="rounded hover:text-brand-500 focus-visible:outline-2 focus-visible:outline-brand-500"
                                    :aria-label="`${pluralize(role.users_count ?? 0, 'user')} with the ${role.name} role`"
                                >
                                    {{ formatNumber(role.users_count) }}
                                </RouterLink>
                                <template v-else>{{
                                    formatNumber(role.users_count ?? 0)
                                }}</template>
                            </dd>
                        </div>
                        <div
                            class="rounded-xl bg-gray-50 px-4 py-3 dark:bg-white/[0.03]"
                        >
                            <dt
                                class="flex items-center gap-1.5 text-theme-xs text-gray-500 dark:text-gray-400"
                            >
                                <KeyRound class="size-3.5" aria-hidden="true" />
                                Permissions
                            </dt>
                            <dd
                                class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            >
                                <template v-if="role.is_super_admin"
                                    >All</template
                                >
                                <template v-else>
                                    {{
                                        formatNumber(
                                            role.permissions_count ?? 0,
                                        )
                                    }}<span
                                        v-if="totalPermissions"
                                        class="text-sm font-normal text-gray-400 dark:text-gray-500"
                                    >
                                        / {{ totalPermissions }}</span
                                    >
                                </template>
                            </dd>
                        </div>
                    </dl>

                    <div
                        v-if="coverage(role) !== null"
                        class="mt-4"
                        role="meter"
                        :aria-valuenow="coverage(role) ?? 0"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="`${role.name} permission coverage`"
                    >
                        <div
                            class="h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                        >
                            <div
                                class="h-full rounded-full bg-brand-500 transition-[width] duration-500"
                                :style="{ width: `${coverage(role)}%` }"
                            />
                        </div>
                        <p
                            class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ coverage(role) }}% of all permissions
                        </p>
                    </div>

                    <div class="mt-auto pt-5">
                        <AppButton
                            variant="outline"
                            block
                            :icon-right="ArrowRight"
                            :to="{
                                name: 'admin.roles.show',
                                params: { id: role.id },
                            }"
                        >
                            {{
                                role.can?.manage_permissions &&
                                $can('roles.manage')
                                    ? 'Edit permissions'
                                    : 'View permissions'
                            }}
                        </AppButton>
                    </div>
                </li>
            </ul>

            <div
                v-if="table.meta && table.meta.last_page > 1"
                class="mt-4 rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <AppPagination
                    :meta="table.meta"
                    :disabled="table.loading"
                    :per-page-options="[25, 50, 100]"
                    @page-change="table.setPage"
                    @per-page-change="table.setPerPage"
                />
            </div>
        </template>

        <RoleNameModal
            v-model:open="nameModal.open"
            :role="nameModal.role"
            @saved="onNameSaved"
        />
    </div>
</template>
