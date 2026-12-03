<script setup lang="ts">
import { Save, ShieldPlus } from '@lucide/vue';
import { computed, watch } from 'vue';
import { createRole, renameRole } from '@/api/admin';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';
import type { Role } from '@/types/admin';
import { toastSilencedError } from '../errors';

/** POST /roles (create) or PUT /roles/{id} (rename a non-system role). */
const props = withDefaults(defineProps<{ role?: Role | null }>(), {
    role: null,
});

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [role: Role, created: boolean] }>();

const isRename = computed(() => props.role !== null);
const formId = computed(() =>
    isRename.value ? `role-rename-${props.role?.id}` : 'role-create',
);

const form = useForm({ name: '' });

watch(
    open,
    (isOpen) => {
        if (isOpen) {
            form.data.name = props.role?.name ?? '';
            form.setDefaults();
            form.clearErrors();
        }
    },
    { immediate: true },
);

const unchanged = computed(
    () =>
        isRename.value &&
        form.data.name.trim().replace(/\s+/g, ' ') === props.role?.name,
);

async function save(): Promise<void> {
    const role = props.role;
    if (unchanged.value) {
        return;
    }
    const name = form.data.name.trim().replace(/\s+/g, ' ');
    const result = await form.submit(
        () => (role ? renameRole(role.id, name) : createRole(name)),
        { onError: toastSilencedError },
    );
    if (result) {
        emit('saved', result.data, role === null);
        open.value = false;
    }
}
</script>

<template>
    <AppModal
        v-model:open="open"
        :title="isRename ? 'Rename role' : 'New role'"
        :description="
            isRename
                ? 'Users keep this role; only its name changes.'
                : 'Create an empty role, then choose its permissions.'
        "
        size="sm"
        :persistent="form.processing"
    >
        <form :id="formId" novalidate @submit.prevent="save">
            <FormInput
                v-model="form.data.name"
                label="Role name"
                placeholder="e.g. Front Desk"
                autocomplete="off"
                :error="form.errors.name"
                :maxlength="100"
                hint="2–100 characters. Must be unique."
                required
                autofocus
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
                :form="formId"
                :icon="isRename ? Save : ShieldPlus"
                :loading="form.processing"
                :disabled="form.data.name.trim().length < 2 || unchanged"
            >
                {{ isRename ? 'Rename' : 'Create role' }}
            </AppButton>
        </template>
    </AppModal>
</template>
