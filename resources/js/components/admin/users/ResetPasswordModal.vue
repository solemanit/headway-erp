<script setup lang="ts">
import { KeyRound } from '@lucide/vue';
import { watch } from 'vue';
import { resetUserPassword } from '@/api/admin';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import { useForm } from '@/composables/useForm';
import type { AdminUser } from '@/types/admin';
import { toastSilencedError } from '../errors';
import PasswordFields from './PasswordFields.vue';

/** POST /users/{id}/reset-password — an administrator sets a new password. */
const props = defineProps<{ user: AdminUser | null }>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ reset: [user: AdminUser] }>();

const form = useForm({ password: '', password_confirmation: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

async function save(): Promise<void> {
    const user = props.user;
    if (!user || form.processing) {
        return;
    }
    if (form.data.password !== form.data.password_confirmation) {
        form.setErrors({
            password_confirmation: ['The passwords do not match.'],
        });
        return;
    }
    const result = await form.submit(
        (data) => resetUserPassword(user.id, data.password),
        {
            onError: toastSilencedError,
            successMessage: (response) =>
                response.message ??
                'The password has been reset and the user has been signed out of all sessions.',
        },
    );
    if (result) {
        emit('reset', user);
        open.value = false;
    }
}
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Reset password"
        :description="
            user ? `Set a new password for ${user.name} (${user.email}).` : ''
        "
        size="md"
        :persistent="form.processing"
    >
        <form
            id="reset-password-form"
            class="space-y-5"
            novalidate
            @submit.prevent="save"
        >
            <AppAlert variant="info">
                The user will be signed out of every device and must sign in
                with the new password. Share it with them securely.
            </AppAlert>
            <PasswordFields
                v-model:password="form.data.password"
                v-model:confirmation="form.data.password_confirmation"
                password-label="New password"
                confirmation-label="Confirm new password"
                :password-error="form.errors.password"
                :confirmation-error="form.errors.password_confirmation"
            />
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
                form="reset-password-form"
                variant="danger"
                :icon="KeyRound"
                :loading="form.processing"
                :disabled="
                    form.data.password === '' ||
                    form.data.password_confirmation === ''
                "
            >
                Reset password
            </AppButton>
        </template>
    </AppModal>
</template>
