<script setup lang="ts">
import { RefreshCcw } from '@lucide/vue';
import { computed, watch } from 'vue';
import { changeStudentStatus } from '@/api/students';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useForm } from '@/composables/useForm';
import type { StudentProfile, StudentStatus } from '@/types/students';
import {
    STATUS_DESCRIPTIONS,
    STUDENT_STATUS_OPTIONS,
    statusRequiresReason,
} from './studentOptions';

/**
 * Change a student's status (POST /students/{id}/status). A reason is required
 * to suspend or deactivate; the change is audited with the reason.
 */
const props = defineProps<{
    student: Pick<StudentProfile, 'id' | 'name' | 'status' | 'status_label'>;
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ updated: [student: StudentProfile] }>();

const FORM_ID = 'student-status-form';

const form = useForm({
    status: null as StudentStatus | null,
    reason: '',
});

const options = computed(() =>
    STUDENT_STATUS_OPTIONS.filter(
        (option) => option.value !== props.student.status,
    ).map((option) => ({
        ...option,
        description: STATUS_DESCRIPTIONS[option.value],
    })),
);

const reasonRequired = computed(() => statusRequiresReason(form.data.status));

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        form.data.status = null;
        form.data.reason = '';
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

async function save(): Promise<void> {
    if (form.processing) {
        return;
    }
    const status = form.data.status;
    if (!status) {
        form.setErrors({ status: ['Choose the new status.'] });
        return;
    }
    if (reasonRequired.value && form.data.reason.trim() === '') {
        form.setErrors({
            reason: [
                'A reason is required when suspending or deactivating a student.',
            ],
        });
        return;
    }
    const result = await form.submit((data) =>
        changeStudentStatus(props.student.id, {
            status,
            reason: data.reason,
        }),
    );
    if (result) {
        emit('updated', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Change status"
        :description="`Update the status of ${student.name}.`"
        :persistent="form.processing"
    >
        <form :id="FORM_ID" class="space-y-5" novalidate @submit.prevent="save">
            <div class="flex items-center gap-2 text-sm">
                <span class="text-gray-500 dark:text-gray-400"
                    >Current status:</span
                >
                <StatusBadge
                    :status="student.status"
                    :label="student.status_label"
                />
            </div>
            <FormSelect
                v-model="form.data.status"
                label="New status"
                placeholder="Select a status"
                :options="options"
                :error="form.errors.status"
                required
            />
            <p
                v-if="form.data.status"
                class="-mt-3 text-theme-xs text-gray-500 dark:text-gray-400"
            >
                {{ STATUS_DESCRIPTIONS[form.data.status] }}
            </p>
            <FormTextarea
                v-model="form.data.reason"
                label="Reason"
                :placeholder="
                    reasonRequired
                        ? 'Why is the status being changed?'
                        : 'Optional note for the audit log'
                "
                :hint="
                    reasonRequired
                        ? 'Required when suspending or deactivating a student.'
                        : 'Optional. Saved in the audit log.'
                "
                :error="form.errors.reason"
                :required="reasonRequired"
                :maxlength="500"
                :rows="3"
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
                :form="FORM_ID"
                :icon="RefreshCcw"
                :loading="form.processing"
                :disabled="!form.data.status"
                >Change status</AppButton
            >
        </template>
    </AppModal>
</template>
