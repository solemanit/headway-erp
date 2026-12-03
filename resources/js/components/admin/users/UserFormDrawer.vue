<script setup lang="ts">
import { Mail, Phone, Save, UserPlus, UserRound } from '@lucide/vue';
import { computed, watch } from 'vue';
import { createUser, updateUser } from '@/api/admin';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import { useForm } from '@/composables/useForm';
import { useAuthStore } from '@/stores/auth';
import type { AdminUser, Role, UserStatus } from '@/types/admin';
import { toastSilencedError } from '../errors';
import PasswordFields from './PasswordFields.vue';
import RoleChecklist from './RoleChecklist.vue';
import { assignableRoles, normalizeRoleNames } from './userActions';

/**
 * Create a user (name, email, phone, password, status, roles) or edit an
 * existing user's profile fields (PUT /users/{id} accepts name, email, phone).
 */
const props = withDefaults(
    defineProps<{
        /** null = create a new user. */
        user?: AdminUser | null;
        roles?: readonly Role[];
        rolesLoading?: boolean;
        rolesError?: string | null;
    }>(),
    { user: null, roles: () => [], rolesError: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [user: AdminUser] }>();

const auth = useAuthStore();

const isEdit = computed(() => props.user !== null);
const formId = computed(() =>
    isEdit.value ? `user-edit-${props.user?.id}` : 'user-create',
);
/** Roles on creation need users.manage (UserPolicy::assignRoles). */
const canAssignRoles = computed(() => auth.can('users.manage'));
const pickableRoles = computed(() =>
    assignableRoles(props.roles, auth.isSuperAdmin),
);

const statusOptions = [
    { value: 'active', label: 'Active — can sign in' },
    { value: 'inactive', label: 'Inactive — cannot sign in' },
];

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    status: 'active' as UserStatus,
    roles: [] as string[],
});

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        const user = props.user;
        form.data.name = user?.name ?? '';
        form.data.email = user?.email ?? '';
        form.data.phone = user?.phone ?? '';
        form.data.password = '';
        form.data.password_confirmation = '';
        form.data.status = user?.status ?? 'active';
        form.data.roles = [];
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

/** 'roles' or 'roles.N' validation message. */
const rolesFieldError = computed(
    () =>
        Object.entries(form.errors).find(
            ([field]) => field === 'roles' || field.startsWith('roles.'),
        )?.[1],
);

function trimmedPhone(): string | null {
    const phone = form.data.phone.trim();
    return phone === '' ? null : phone;
}

async function save(): Promise<void> {
    if (form.processing) {
        return;
    }
    const user = props.user;
    if (!user && form.data.password !== form.data.password_confirmation) {
        form.setErrors({
            password_confirmation: ['The passwords do not match.'],
        });
        return;
    }

    const result = await form.submit(
        (data) =>
            user
                ? updateUser(user.id, {
                      name: data.name.trim(),
                      email: data.email.trim(),
                      phone: trimmedPhone(),
                  })
                : createUser({
                      name: data.name.trim(),
                      email: data.email.trim(),
                      phone: trimmedPhone(),
                      password: data.password,
                      password_confirmation: data.password_confirmation,
                      status: data.status,
                      ...(canAssignRoles.value
                          ? { roles: normalizeRoleNames(data.roles) }
                          : {}),
                  }),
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
        :title="isEdit ? 'Edit user' : 'New user'"
        :description="
            isEdit
                ? 'Update the name and contact details. Status, roles and passwords have their own actions.'
                : 'Create a sign-in account for a staff member.'
        "
        size="lg"
        :persistent="form.processing"
    >
        <form :id="formId" class="space-y-5" novalidate @submit.prevent="save">
            <FormInput
                v-model="form.data.name"
                label="Full name"
                autocomplete="off"
                :icon="UserRound"
                :error="form.errors.name"
                :maxlength="150"
                required
                autofocus
            />
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <FormInput
                    v-model="form.data.email"
                    label="Email address"
                    type="email"
                    autocomplete="off"
                    :icon="Mail"
                    :error="form.errors.email"
                    :maxlength="255"
                    required
                />
                <FormInput
                    v-model="form.data.phone"
                    label="Phone"
                    type="tel"
                    autocomplete="off"
                    :icon="Phone"
                    :error="form.errors.phone"
                    :maxlength="30"
                    placeholder="+880 1XXX-XXXXXX"
                />
            </div>

            <template v-if="!isEdit">
                <PasswordFields
                    v-model:password="form.data.password"
                    v-model:confirmation="form.data.password_confirmation"
                    :password-error="form.errors.password"
                    :confirmation-error="form.errors.password_confirmation"
                />
                <FormSelect
                    v-model="form.data.status"
                    label="Status"
                    :options="statusOptions"
                    :error="form.errors.status"
                />
                <RoleChecklist
                    v-if="canAssignRoles"
                    v-model="form.data.roles"
                    :roles="pickableRoles"
                    :loading="rolesLoading"
                    :load-error="rolesError"
                    :error="rolesFieldError"
                    description="Roles decide what the user can see and do. You can change them later."
                />
            </template>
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
                :form="formId"
                :icon="isEdit ? Save : UserPlus"
                :loading="form.processing"
                :disabled="isEdit && !form.isDirty"
            >
                {{ isEdit ? 'Save changes' : 'Create user' }}
            </AppButton>
        </template>
    </AppDrawer>
</template>
