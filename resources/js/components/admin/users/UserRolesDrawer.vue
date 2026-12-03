<script setup lang="ts">
import { Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { updateUserRoles } from '@/api/admin';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import { useForm } from '@/composables/useForm';
import { useAuthStore } from '@/stores/auth';
import type { AdminUser, Role } from '@/types/admin';
import { toastSilencedError } from '../errors';
import RoleChecklist from './RoleChecklist.vue';
import { assignableRoles, normalizeRoleNames, sameRoles } from './userActions';

/** PUT /users/{id}/roles — replace a user's roles (users.manage). */
const props = withDefaults(
    defineProps<{
        user: AdminUser | null;
        roles?: readonly Role[];
        rolesLoading?: boolean;
        rolesError?: string | null;
    }>(),
    { roles: () => [], rolesError: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [user: AdminUser] }>();

const auth = useAuthStore();

const pickableRoles = computed(() =>
    assignableRoles(props.roles, auth.isSuperAdmin),
);

const form = useForm({ roles: [] as string[] });

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.data.roles = [...(props.user?.roles ?? [])];
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

const unchanged = computed(() =>
    sameRoles(form.data.roles, props.user?.roles ?? []),
);

const rolesFieldError = computed(
    () =>
        Object.entries(form.errors).find(
            ([field]) => field === 'roles' || field.startsWith('roles.'),
        )?.[1],
);

async function save(): Promise<void> {
    const user = props.user;
    if (!user || unchanged.value) {
        return;
    }
    const result = await form.submit(
        (data) => updateUserRoles(user.id, normalizeRoleNames(data.roles)),
        { onError: toastSilencedError },
    );
    if (result) {
        emit('saved', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppDrawer
        v-model:open="open"
        title="Manage roles"
        description="Roles decide what this user can see and do. Changes apply on their next request."
        size="md"
        :persistent="form.processing"
    >
        <div
            v-if="user"
            class="mb-5 flex items-center gap-3 rounded-xl bg-gray-50 p-3 dark:bg-white/[0.03]"
        >
            <AppAvatar
                :src="user.avatar_url"
                :name="user.name"
                size="md"
                decorative
            />
            <div class="min-w-0">
                <p
                    class="truncate text-sm font-semibold text-gray-800 dark:text-white/90"
                >
                    {{ user.name }}
                </p>
                <p
                    class="truncate text-theme-xs text-gray-500 dark:text-gray-400"
                >
                    {{ user.email }}
                </p>
            </div>
        </div>

        <form id="user-roles-form" novalidate @submit.prevent="save">
            <RoleChecklist
                v-model="form.data.roles"
                :roles="pickableRoles"
                :loading="rolesLoading"
                :load-error="rolesError"
                :error="rolesFieldError"
                label="Assigned roles"
            />
            <AppAlert
                v-if="
                    !rolesLoading && !rolesError && form.data.roles.length === 0
                "
                variant="warning"
                class="mt-4"
            >
                Without a role this user can sign in but will not have access to
                any module.
            </AppAlert>
        </form>

        <template #footer>
            <AppButton
                variant="outline"
                :disabled="form.processing"
                @click="open = false"
                >Cancel</AppButton
            >
            <AppButton
                type="submit"
                form="user-roles-form"
                :icon="Save"
                :loading="form.processing"
                :disabled="unchanged || !!rolesError"
            >
                Save roles
            </AppButton>
        </template>
    </AppDrawer>
</template>
