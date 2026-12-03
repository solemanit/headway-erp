<script setup lang="ts">
import { UserPlus } from '@lucide/vue';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import type { StudentMatch } from '@/types/students';
import StudentMatchList from './StudentMatchList.vue';

/**
 * Shown when the API answers 422 `possible_duplicate`: lists the existing
 * students with the same name and phone. "Save anyway" resubmits with
 * confirm_duplicate=1 (the confirmation is audited by the API).
 */
withDefaults(
    defineProps<{
        matches: readonly StudentMatch[];
        message?: string;
        /** "register" on the registration form, "update" when editing. */
        mode?: 'register' | 'update';
        processing?: boolean;
    }>(),
    { message: '', mode: 'register', processing: false },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Possible duplicate student"
        :description="
            mode === 'register'
                ? 'This student may already be registered. Check the records below before creating another profile.'
                : 'Another student already has this name and phone number.'
        "
        size="lg"
        :persistent="processing"
    >
        <AppAlert v-if="message" variant="warning" class="mb-4">
            {{ message }}
        </AppAlert>
        <StudentMatchList :matches="matches" />
        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            Open a record to compare it. If this is a different person,
            {{
                mode === 'register'
                    ? 'register the student anyway'
                    : 'save the changes anyway'
            }}
            — the confirmation is recorded in the audit log.
        </p>

        <template #footer>
            <AppButton
                variant="outline"
                :disabled="processing"
                @click="open = false"
                >Review the form</AppButton
            >
            <AppButton
                :icon="UserPlus"
                :loading="processing"
                @click="emit('confirm')"
                >{{
                    mode === 'register' ? 'Register anyway' : 'Save anyway'
                }}</AppButton
            >
        </template>
    </AppModal>
</template>
