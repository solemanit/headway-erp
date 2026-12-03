<script setup lang="ts">
import {
    KeyRound,
    Pencil,
    Plus,
    ShieldCheck,
    Trash,
    UserCheck,
    UserX,
    Users,
} from '@lucide/vue';
import { computed, onMounted, reactive, ref } from 'vue';
import {
    activateUser,
    deactivateUser,
    deleteUser,
    fetchAllRoles,
    listUsers,
} from '@/api/admin';
import { adminErrorMessage, confirmAction } from '@/components/admin/errors';
import ResetPasswordModal from '@/components/admin/users/ResetPasswordModal.vue';
import RoleBadges from '@/components/admin/users/RoleBadges.vue';
import UserFormDrawer from '@/components/admin/users/UserFormDrawer.vue';
import UserRolesDrawer from '@/components/admin/users/UserRolesDrawer.vue';
import {
    availableUserActions,
    type UserActionKey,
} from '@/components/admin/users/userActions';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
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
import type { AdminUser, Role } from '@/types/admin';
import { formatDate, formatDateTime, formatRelativeTime } from '@/utils/format';

const auth = useAuthStore();
const toast = useToast();
const { confirm } = useConfirm();

const table = useTable<AdminUser>(
    (params, { signal }) => listUsers(params, { signal }),
    {
        defaultSort: 'name',
        defaultFilters: { status: null, role: null },
    },
);

const columns: TableColumn[] = [
    { key: 'name', label: 'User', sortable: true },
    { key: 'phone', label: 'Phone', hideBelow: 'lg' },
    { key: 'roles', label: 'Roles', hideBelow: 'md' },
    { key: 'status', label: 'Status' },
    {
        key: 'last_login_at',
        label: 'Last login',
        sortable: true,
        hideBelow: 'sm',
    },
    { key: 'created_at', label: 'Created', sortable: true, hideBelow: 'xl' },
];

const statusOptions = [
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

/* ---------------- Roles (filter + pickers) ---------------- */

const roles = ref<Role[]>([]);
const rolesLoading = ref(false);
const rolesError = ref<string | null>(null);
const canListRoles = computed(() => auth.can('roles.view'));

const roleOptions = computed(() =>
    roles.value.map((role) => ({ value: role.name, label: role.name })),
);

async function loadRoles(): Promise<void> {
    if (!canListRoles.value) {
        rolesError.value =
            'Your account cannot list roles (the “Roles & Permissions: View” permission is required).';
        return;
    }
    rolesLoading.value = true;
    rolesError.value = null;
    try {
        roles.value = await fetchAllRoles({ silent: true });
    } catch (error: unknown) {
        rolesError.value = `Roles could not be loaded: ${adminErrorMessage(error)}`;
    } finally {
        rolesLoading.value = false;
    }
}

onMounted(() => {
    void loadRoles();
});

/* ---------------- Drawers & modals ---------------- */

const formDrawer = reactive<{ open: boolean; user: AdminUser | null }>({
    open: false,
    user: null,
});
const rolesDrawer = reactive<{ open: boolean; user: AdminUser | null }>({
    open: false,
    user: null,
});
const resetModal = reactive<{ open: boolean; user: AdminUser | null }>({
    open: false,
    user: null,
});

function openCreate(): void {
    formDrawer.user = null;
    formDrawer.open = true;
}

function openEdit(user: AdminUser): void {
    formDrawer.user = user;
    formDrawer.open = true;
}

function openRoles(user: AdminUser): void {
    rolesDrawer.user = user;
    rolesDrawer.open = true;
    if (roles.value.length === 0 && !rolesLoading.value) {
        void loadRoles();
    }
}

function openReset(user: AdminUser): void {
    resetModal.user = user;
    resetModal.open = true;
}

function onSaved(): void {
    void table.reload();
    // users_count on the role cards changes with role assignments.
    if (canListRoles.value) {
        void loadRoles();
    }
}

/* ---------------- Actions ---------------- */

async function toggleStatus(user: AdminUser): Promise<void> {
    const activating = user.status !== 'active';
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: activating ? 'Activate user?' : 'Deactivate user?',
        message: activating
            ? `${user.name} will be able to sign in again with their existing password.`
            : `${user.name} will be signed out of every device immediately, their API tokens will be revoked and they will not be able to sign in until reactivated.`,
        confirmText: activating ? 'Activate' : 'Deactivate',
        variant: activating ? 'success' : 'warning',
        icon: activating ? UserCheck : UserX,
        onConfirm: confirmAction(async () => {
            const response = activating
                ? await activateUser(user.id)
                : await deactivateUser(user.id);
            outcome.message = response.message;
        }),
    });
    if (confirmed) {
        toast.success(
            outcome.message ??
                (activating ? 'User activated.' : 'User deactivated.'),
        );
        await table.reload();
    }
}

async function remove(user: AdminUser): Promise<void> {
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: 'Delete user?',
        message: `${user.name} (${user.email}) will be signed out everywhere and removed from the user list. Their audit history is kept.`,
        confirmText: 'Delete user',
        variant: 'danger',
        icon: Trash,
        onConfirm: confirmAction(async () => {
            const response = await deleteUser(user.id);
            outcome.message = response.message;
        }),
    });
    if (confirmed) {
        toast.success(outcome.message ?? 'User deleted.');
        await table.reload();
    }
}

const ACTION_ITEMS: Record<UserActionKey, (user: AdminUser) => DropdownItem> = {
    edit: (user) => ({
        label: 'Edit details',
        icon: Pencil,
        onSelect: () => openEdit(user),
    }),
    roles: (user) => ({
        label: 'Manage roles',
        icon: ShieldCheck,
        onSelect: () => openRoles(user),
    }),
    'reset-password': (user) => ({
        label: 'Reset password',
        icon: KeyRound,
        onSelect: () => openReset(user),
    }),
    activate: (user) => ({
        label: 'Activate',
        icon: UserCheck,
        separatorBefore: true,
        onSelect: () => void toggleStatus(user),
    }),
    deactivate: (user) => ({
        label: 'Deactivate',
        icon: UserX,
        separatorBefore: true,
        onSelect: () => void toggleStatus(user),
    }),
    delete: (user) => ({
        label: 'Delete',
        icon: Trash,
        variant: 'danger',
        separatorBefore: true,
        onSelect: () => void remove(user),
    }),
};

function actionsFor(user: AdminUser): DropdownItem[] {
    const keys = availableUserActions(user);
    return keys.map((key, index) => {
        const item = ACTION_ITEMS[key](user);
        // Keep one separator between the edit group and the status/delete group.
        const previous = keys[index - 1];
        const separate =
            item.separatorBefore === true &&
            previous !== undefined &&
            (previous === 'edit' ||
                previous === 'roles' ||
                previous === 'reset-password');
        return { ...item, separatorBefore: separate };
    });
}

function isSelf(user: AdminUser): boolean {
    return auth.user?.id === user.id;
}

/* ---------------- Filters ---------------- */

const statusFilter = computed({
    get: () => (table.params.filter.status as string | null) ?? null,
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setFilter('status', (value as string | null) ?? null),
});

const roleFilter = computed({
    get: () => (table.params.filter.role as string | null) ?? null,
    set: (value: string | number | (string | number)[] | null | undefined) =>
        table.setFilter('role', (value as string | null) ?? null),
});
</script>

<template>
    <div>
        <PageHeader
            title="Users"
            description="Staff accounts that can sign in, their roles and status."
        >
            <template #actions>
                <AppButton
                    v-can="'users.create'"
                    :icon="Plus"
                    @click="openCreate"
                    >New user</AppButton
                >
            </template>
        </PageHeader>

        <FilterBar
            :show-reset="table.hasActiveFilters"
            @reset="table.resetFilters()"
        >
            <SearchInput
                v-model="table.params.search"
                placeholder="Search name, email or phone…"
                label="Search users"
            />
            <FilterDropdown
                v-model="statusFilter"
                label="Status"
                :options="statusOptions"
            />
            <FilterDropdown
                v-if="canListRoles && roleOptions.length > 0"
                v-model="roleFilter"
                label="Role"
                :options="roleOptions"
            />
        </FilterBar>

        <DataTable
            :columns="columns"
            :rows="table.rows"
            :loading="table.loading"
            :error="table.error?.message"
            :sort="table.params.sort"
            :empty-icon="Users"
            :empty-title="
                table.hasActiveFilters ? 'No matching users' : 'No users yet'
            "
            :empty-description="
                table.hasActiveFilters
                    ? 'Try another search term or clear the filters.'
                    : 'Create the first staff account to get started.'
            "
            caption="Users"
            @update:sort="table.setSort($event ?? null)"
            @retry="table.reload()"
        >
            <template #cell-name="{ row }">
                <div class="flex min-w-0 items-center gap-3">
                    <AppAvatar
                        :src="row.avatar_url"
                        :name="row.name"
                        size="md"
                        decorative
                    />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="truncate font-medium text-gray-800 dark:text-white/90"
                                >{{ row.name }}</span
                            >
                            <AppBadge v-if="isSelf(row)" tone="brand"
                                >You</AppBadge
                            >
                        </div>
                        <p
                            class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ row.email }}
                        </p>
                        <RoleBadges
                            :roles="row.roles ?? []"
                            :max="2"
                            class="mt-1.5 md:hidden"
                        />
                    </div>
                </div>
            </template>

            <template #cell-phone="{ row }">
                <span class="whitespace-nowrap">{{ row.phone || '—' }}</span>
            </template>

            <template #cell-roles="{ row }">
                <RoleBadges :roles="row.roles ?? []" :max="2" />
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status_label" />
            </template>

            <template #cell-last_login_at="{ row }">
                <span
                    v-if="row.last_login_at"
                    class="whitespace-nowrap"
                    :title="`${formatDateTime(row.last_login_at)}${row.last_login_ip ? ` · ${row.last_login_ip}` : ''}`"
                >
                    {{ formatRelativeTime(row.last_login_at) }}
                </span>
                <span v-else class="text-gray-400 dark:text-gray-500"
                    >Never</span
                >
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

        <UserFormDrawer
            v-model:open="formDrawer.open"
            :user="formDrawer.user"
            :roles="roles"
            :roles-loading="rolesLoading"
            :roles-error="rolesError"
            @saved="onSaved"
        />
        <UserRolesDrawer
            v-model:open="rolesDrawer.open"
            :user="rolesDrawer.user"
            :roles="roles"
            :roles-loading="rolesLoading"
            :roles-error="rolesError"
            @saved="onSaved"
        />
        <ResetPasswordModal
            v-model:open="resetModal.open"
            :user="resetModal.user"
        />
    </div>
</template>
