<script setup lang="ts">
import {
    ArrowLeft,
    KeyRound,
    LayoutGrid,
    LockKeyhole,
    Pencil,
    RotateCcw,
    Save,
    SearchX,
    ShieldAlert,
    Trash,
    Undo2,
    Users,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import {
    onBeforeRouteLeave,
    onBeforeRouteUpdate,
    useRoute,
    useRouter,
} from 'vue-router';
import {
    deleteRole,
    fetchPermissionMatrix,
    getRole,
    updateRolePermissions,
} from '@/api/admin';
import { ApiError, isApiError } from '@/api/types';
import { adminErrorMessage, confirmAction } from '@/components/admin/errors';
import PermissionMatrixTable from '@/components/admin/roles/PermissionMatrixTable.vue';
import {
    filterPermissionGroups,
    matrixPermissionNames,
    modulePermissionNames,
    usePermissionMatrix,
} from '@/components/admin/roles/permissionMatrix';
import RoleNameModal from '@/components/admin/roles/RoleNameModal.vue';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SearchInput from '@/components/ui/SearchInput.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import StatisticsCard from '@/components/ui/StatisticsCard.vue';
import type { DropdownItem } from '@/components/ui/types';
import type { BreadcrumbItem } from '@/composables/useBreadcrumbs';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { applyDocumentTitle } from '@/router/guards';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import type { PermissionMatrix, Role } from '@/types/admin';
import { formatNumber, pluralize } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const settings = useSettingsStore();
const toast = useToast();
const { confirm } = useConfirm();

const role = ref<Role | null>(null);
const matrix = shallowRef<PermissionMatrix | null>(null);
const loading = ref(true);
const loadError = ref<ApiError | null>(null);
const saving = ref(false);
const search = ref('');

/** Non-Super-Admins cannot grant permissions they do not hold (RolePolicy). */
const state = usePermissionMatrix({
    isLocked: (name) => !auth.isSuperAdmin && !auth.permissions.has(name),
});

/* ---------------- Loading ---------------- */

let requestId = 0;

async function load(id: number): Promise<void> {
    requestId += 1;
    const current = requestId;
    loading.value = true;
    loadError.value = null;
    try {
        const [roleResponse, matrixResponse] = await Promise.all([
            getRole(id),
            matrix.value ? Promise.resolve(null) : fetchPermissionMatrix(),
        ]);
        if (current !== requestId) {
            return;
        }
        if (matrixResponse) {
            matrix.value = matrixResponse.data;
        }
        role.value = roleResponse.data;
        state.load(roleResponse.data.permissions ?? []);
        search.value = '';
        applyDocumentTitle(
            `${roleResponse.data.name} · Roles`,
            settings.instituteName,
        );
    } catch (error: unknown) {
        if (current !== requestId) {
            return;
        }
        role.value = null;
        loadError.value = isApiError(error)
            ? error
            : new ApiError({
                  status: 0,
                  message: 'Unable to load the role. Please try again.',
              });
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}

const roleId = computed(() => Number(route.params.id));

watch(
    roleId,
    (id) => {
        if (Number.isInteger(id) && id > 0) {
            void load(id);
        }
    },
    { immediate: true },
);

/* ---------------- Permissions & editability ---------------- */

const isSuperAdminRole = computed(() => role.value?.is_super_admin === true);
const canManage = computed(() => auth.can('roles.manage'));
const blockedByEscalation = computed(
    () =>
        !!role.value &&
        !isSuperAdminRole.value &&
        canManage.value &&
        role.value.can?.manage_permissions === false,
);
const editable = computed(
    () =>
        !!role.value &&
        !isSuperAdminRole.value &&
        canManage.value &&
        !blockedByEscalation.value,
);

const allNames = computed(() =>
    matrix.value ? matrixPermissionNames(matrix.value) : [],
);
const filteredGroups = computed(() =>
    matrix.value
        ? filterPermissionGroups(matrix.value.groups, search.value)
        : [],
);
const grantedTotal = computed(() =>
    isSuperAdminRole.value
        ? allNames.value.length
        : state.count(allNames.value),
);
const modulesWithAccess = computed(() => {
    if (!matrix.value) {
        return 0;
    }
    const actions = matrix.value.actions;
    const modules = matrix.value.groups.flatMap((group) => group.modules);
    if (isSuperAdminRole.value) {
        return modules.length;
    }
    return modules.filter(
        (module) => state.count(modulePermissionNames(module, actions)) > 0,
    ).length;
});
const moduleTotal = computed(
    () =>
        matrix.value?.groups.reduce(
            (sum, group) => sum + group.modules.length,
            0,
        ) ?? 0,
);
const lockedCount = computed(() =>
    editable.value
        ? allNames.value.filter(
              (name) => state.isLocked(name) && !state.has(name),
          ).length
        : 0,
);
const coverage = computed(() =>
    allNames.value.length > 0
        ? Math.round((grantedTotal.value / allNames.value.length) * 100)
        : 0,
);
const changeCount = computed(
    () => state.diff.value.added.length + state.diff.value.removed.length,
);

/* ---------------- Save / discard ---------------- */

async function save(): Promise<void> {
    const current = role.value;
    if (!current || !editable.value || !state.isDirty.value || saving.value) {
        return;
    }
    saving.value = true;
    const permissions = state.payload.value.permissions;
    try {
        const response = await updateRolePermissions(current.id, permissions);
        role.value = response.data;
        state.load(response.data.permissions ?? permissions);
        toast.success(response.message ?? 'Role permissions updated.');
        // Editing one of your own roles changes what you can see.
        if (auth.roles.includes(response.data.name)) {
            auth.fetchMe().catch(() => undefined);
        }
    } catch (error: unknown) {
        const handledElsewhere =
            isApiError(error) &&
            (error.status === 401 || error.code === 'account_inactive');
        if (!handledElsewhere) {
            toast.error(adminErrorMessage(error));
        }
    } finally {
        saving.value = false;
    }
}

function discard(): void {
    state.reset();
}

/* ---------------- Leave guard ---------------- */

let bypassGuard = false;

async function confirmLeave(): Promise<boolean> {
    if (bypassGuard || !state.isDirty.value) {
        return true;
    }
    return confirm({
        title: 'Discard unsaved changes?',
        message: `You have ${pluralize(changeCount.value, 'unsaved permission change')} on the “${role.value?.name ?? ''}” role. Leave without saving?`,
        confirmText: 'Discard changes',
        cancelText: 'Keep editing',
        variant: 'warning',
        icon: ShieldAlert,
    });
}

onBeforeRouteLeave(() => confirmLeave());
onBeforeRouteUpdate((to, from) =>
    to.params.id === from.params.id ? true : confirmLeave(),
);

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (state.isDirty.value && !bypassGuard) {
        event.preventDefault();
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (
        (event.ctrlKey || event.metaKey) &&
        event.key.toLowerCase() === 's' &&
        editable.value
    ) {
        event.preventDefault();
        void save();
    }
}

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    window.removeEventListener('keydown', onKeydown);
});

/* ---------------- Rename / delete ---------------- */

const renameOpen = ref(false);

function onRenamed(updated: Role): void {
    // Keep the matrix selection (and any unsaved changes) — only the name changed.
    const current = role.value;
    role.value = current ? { ...current, ...updated } : updated;
    applyDocumentTitle(`${updated.name} · Roles`, settings.instituteName);
}

async function remove(): Promise<void> {
    const current = role.value;
    if (!current) {
        return;
    }
    const outcome: { message: string | null } = { message: null };
    const confirmed = await confirm({
        title: `Delete the “${current.name}” role?`,
        message:
            (current.users_count ?? 0) > 0
                ? `${pluralize(current.users_count ?? 0, 'user')} still ${current.users_count === 1 ? 'has' : 'have'} this role. Reassign them first — the role cannot be deleted while it is in use.`
                : 'The role and its permission set will be removed. This cannot be undone.',
        confirmText: 'Delete role',
        variant: 'danger',
        icon: Trash,
        onConfirm: confirmAction(async () => {
            const response = await deleteRole(current.id);
            outcome.message = response.message;
        }),
    });
    if (confirmed) {
        bypassGuard = true;
        toast.success(outcome.message ?? 'Role deleted.');
        await router.push({ name: 'admin.roles.index' });
    }
}

const headerActions = computed<DropdownItem[]>(() => {
    const current = role.value;
    if (!current) {
        return [];
    }
    const items: DropdownItem[] = [];
    if (current.can?.edit) {
        items.push({
            label: 'Rename role',
            icon: Pencil,
            onSelect: () => {
                renameOpen.value = true;
            },
        });
    }
    if (current.can?.delete) {
        items.push({
            label: 'Delete role',
            icon: Trash,
            variant: 'danger',
            separatorBefore: true,
            onSelect: () => void remove(),
        });
    }
    return items;
});

/* ---------------- Header ---------------- */

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { label: 'Dashboard', to: '/' },
    { label: 'Administration' },
    { label: 'Roles & Permissions', to: '/admin/roles' },
    { label: role.value?.name ?? 'Role' },
]);

const usersLink = computed(() =>
    role.value
        ? {
              name: 'admin.users.index',
              query: { 'filter[role]': role.value.name },
          }
        : undefined,
);

const notFound = computed(() => loadError.value?.status === 404);

const legend = {
    added: 'bg-success-50 ring-1 ring-success-200 dark:bg-success-500/10 dark:ring-success-500/30',
    removed:
        'bg-error-50 ring-1 ring-error-200 dark:bg-error-500/10 dark:ring-error-500/30',
} as const;
</script>

<template>
    <div>
        <!-- Loading -->
        <template v-if="loading && !role">
            <div class="mb-6 space-y-3" aria-busy="true">
                <SkeletonBlock class="h-4 w-64" />
                <SkeletonBlock class="h-8 w-72" />
                <SkeletonBlock class="h-4 w-96 max-w-full" />
            </div>
            <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <SkeletonBlock
                    v-for="index in 3"
                    :key="index"
                    rounded="xl"
                    class="h-28"
                />
            </div>
            <div
                class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <SkeletonBlock class="h-10 w-72" rounded="lg" />
                <SkeletonBlock
                    v-for="row in 8"
                    :key="row"
                    class="h-10 w-full"
                    rounded="lg"
                />
            </div>
        </template>

        <!-- Error / not found -->
        <template v-else-if="loadError && !role">
            <PageHeader title="Role" :breadcrumbs="breadcrumbs" />
            <div
                class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
            >
                <EmptyState
                    :icon="notFound ? SearchX : ShieldAlert"
                    :title="
                        notFound ? 'Role not found' : 'Unable to load the role'
                    "
                    :description="
                        notFound
                            ? 'It may have been deleted. Go back to the role list to pick another one.'
                            : adminErrorMessage(loadError)
                    "
                >
                    <AppButton
                        variant="outline"
                        size="sm"
                        :icon="ArrowLeft"
                        :to="{ name: 'admin.roles.index' }"
                        >All roles</AppButton
                    >
                    <AppButton
                        v-if="!notFound"
                        size="sm"
                        :icon="RotateCcw"
                        @click="load(roleId)"
                        >Retry</AppButton
                    >
                </EmptyState>
            </div>
        </template>

        <template v-else-if="role && matrix">
            <PageHeader
                :title="role.name"
                :breadcrumbs="breadcrumbs"
                :back-to="{ name: 'admin.roles.index' }"
                back-label="Back to roles"
            >
                <template #meta>
                    <AppBadge
                        v-if="role.is_super_admin"
                        tone="brand"
                        :icon="LockKeyhole"
                        >Super Admin</AppBadge
                    >
                    <AppBadge v-if="role.is_system" tone="gray"
                        >System role</AppBadge
                    >
                    <AppBadge v-else tone="info">Custom role</AppBadge>
                </template>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{
                        editable
                            ? 'Tick the actions this role may perform in each module, then save.'
                            : 'Permissions granted to users with this role.'
                    }}
                </p>
                <template #actions>
                    <AppButton
                        v-if="$can('users.view') && usersLink"
                        variant="outline"
                        :icon="Users"
                        :to="usersLink"
                        >View users</AppButton
                    >
                    <AppDropdown
                        v-if="headerActions.length > 0"
                        :items="headerActions"
                        label="Role actions"
                    />
                </template>
            </PageHeader>

            <!-- Read-only explanations -->
            <AppAlert
                v-if="isSuperAdminRole"
                variant="info"
                title="Super Admin always has every permission"
                :icon="LockKeyhole"
                class="mb-6"
            >
                This role bypasses permission checks entirely, so its matrix is
                shown read-only. It cannot be edited, renamed or deleted.
            </AppAlert>
            <AppAlert
                v-else-if="!canManage"
                variant="info"
                title="View only"
                class="mb-6"
            >
                Changing a role's permissions requires the “Roles &amp;
                Permissions — Manage” permission.
            </AppAlert>
            <AppAlert
                v-else-if="blockedByEscalation"
                variant="warning"
                title="You cannot change this role"
                class="mb-6"
            >
                It includes permissions your own account does not have. Ask a
                Super Admin to change it.
            </AppAlert>

            <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <StatisticsCard
                    title="Permissions granted"
                    :value="
                        isSuperAdminRole
                            ? 'All'
                            : `${formatNumber(grantedTotal)} / ${formatNumber(allNames.length)}`
                    "
                    :icon="KeyRound"
                    :description="`${coverage}% of all permissions`"
                />
                <StatisticsCard
                    title="Modules with access"
                    :value="`${formatNumber(modulesWithAccess)} / ${formatNumber(moduleTotal)}`"
                    :icon="LayoutGrid"
                    tone="info"
                    :description="
                        isSuperAdminRole
                            ? 'Every module'
                            : 'Modules with at least one action'
                    "
                />
                <StatisticsCard
                    title="Users with this role"
                    :value="role.users_count ?? 0"
                    :icon="Users"
                    tone="success"
                    :to="$can('users.view') ? usersLink : undefined"
                    :description="
                        $can('users.view') && (role.users_count ?? 0) > 0
                            ? 'Open the filtered user list'
                            : 'Assign roles from the Users page'
                    "
                />
            </div>

            <AppCard padding="none" class="overflow-hidden dark:bg-gray-900">
                <template #header>
                    <div
                        class="flex w-full flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <SearchInput
                            v-model="search"
                            :debounce="150"
                            placeholder="Filter modules…"
                            label="Filter modules"
                        />
                        <div
                            class="flex flex-wrap items-center gap-x-4 gap-y-2 text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            <span
                                v-if="lockedCount > 0"
                                class="inline-flex items-center gap-1.5"
                                :title="`${lockedCount} permissions you do not hold yourself cannot be granted.`"
                            >
                                <LockKeyhole
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ formatNumber(lockedCount) }} locked
                            </span>
                            <template v-if="editable">
                                <span class="inline-flex items-center gap-1.5">
                                    <span
                                        class="size-3 rounded"
                                        :class="legend.added"
                                        aria-hidden="true"
                                    />
                                    To be granted
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span
                                        class="size-3 rounded"
                                        :class="legend.removed"
                                        aria-hidden="true"
                                    />
                                    To be revoked
                                </span>
                            </template>
                            <AppBadge
                                v-if="state.isDirty.value"
                                tone="warning"
                                dot
                                >{{
                                    pluralize(changeCount, 'unsaved change')
                                }}</AppBadge
                            >
                            <AppBadge v-else-if="editable" tone="success" dot
                                >All changes saved</AppBadge
                            >
                        </div>
                    </div>
                </template>

                <PermissionMatrixTable
                    v-if="filteredGroups.length > 0"
                    :matrix="matrix"
                    :groups="filteredGroups"
                    :state="state"
                    :readonly="!editable"
                    :all-granted="isSuperAdminRole"
                    :role-name="role.name"
                />
                <EmptyState
                    v-else
                    :icon="SearchX"
                    title="No modules match"
                    :description="`Nothing matches “${search}”. Try a module or group name.`"
                    compact
                >
                    <AppButton variant="outline" size="sm" @click="search = ''"
                        >Clear filter</AppButton
                    >
                </EmptyState>
            </AppCard>

            <!-- Sticky save bar -->
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="translate-y-4 opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="translate-y-4 opacity-0"
            >
                <div
                    v-if="editable && state.isDirty.value"
                    class="sticky bottom-4 z-40 mt-4"
                    role="region"
                    aria-label="Unsaved changes"
                >
                    <div
                        class="mx-auto flex max-w-3xl flex-col gap-3 rounded-2xl border border-gray-200 bg-white/95 p-3 pl-4 shadow-theme-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between dark:border-gray-700 dark:bg-gray-900/95"
                    >
                        <p
                            class="text-sm text-gray-700 dark:text-gray-300"
                            aria-live="polite"
                        >
                            <span class="font-medium">Unsaved changes:</span>
                            <span
                                class="ml-1 font-semibold text-success-600 dark:text-success-500"
                                >+{{ state.diff.value.added.length }}</span
                            >
                            granted,
                            <span
                                class="font-semibold text-error-600 dark:text-error-500"
                                >−{{ state.diff.value.removed.length }}</span
                            >
                            revoked
                        </p>
                        <div class="flex gap-2">
                            <AppButton
                                variant="outline"
                                size="sm"
                                :icon="Undo2"
                                :disabled="saving"
                                @click="discard"
                                >Discard</AppButton
                            >
                            <AppButton
                                size="sm"
                                :icon="Save"
                                :loading="saving"
                                @click="save"
                                >Save permissions</AppButton
                            >
                        </div>
                    </div>
                </div>
            </Transition>

            <RoleNameModal
                v-model:open="renameOpen"
                :role="role"
                @saved="onRenamed"
            />
        </template>
    </div>
</template>
