<script setup lang="ts">
import { Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { updateCourseDocument } from '@/api/academic';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import { useForm } from '@/composables/useForm';
import type { CourseDocument, CourseModule } from '@/types/academic';
import { toId } from './courseForm';
import { moduleOptions } from './documentUpload';

/** Edit a document's title, description and module (the file is replaced separately). */
const props = withDefaults(
    defineProps<{
        document: CourseDocument | null;
        modules?: readonly CourseModule[];
    }>(),
    { modules: () => [] },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [document: CourseDocument] }>();

const form = useForm({
    title: '',
    description: '',
    course_module_id: null as number | string | null,
});

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        const document = props.document;
        form.data.title = document?.title ?? '';
        form.data.description = document?.description ?? '';
        form.data.course_module_id = document?.course_module_id ?? null;
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

const options = computed(() => [
    { value: '', label: 'No module' },
    ...moduleOptions(props.modules),
]);

const moduleValue = computed({
    get: () =>
        form.data.course_module_id === null
            ? ''
            : String(form.data.course_module_id),
    set: (value: string | number | (string | number)[] | null | undefined) => {
        form.data.course_module_id = Array.isArray(value)
            ? (value[0] ?? null)
            : value === '' || value === undefined
              ? null
              : value;
    },
});

async function save(): Promise<void> {
    const document = props.document;
    if (form.processing || !document) {
        return;
    }
    const result = await form.submit((data) => {
        const description = data.description.trim();
        return updateCourseDocument(document.id, {
            title: data.title.trim().replace(/\s+/g, ' '),
            description: description === '' ? null : description,
            course_module_id: toId(data.course_module_id),
        });
    });

    if (result) {
        emit('saved', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppDrawer
        v-model:open="open"
        title="Edit document details"
        :description="document ? `${document.original_name} · version ${document.version}` : undefined"
        size="md"
        :persistent="form.processing"
    >
        <form
            id="course-document-edit"
            class="space-y-5"
            novalidate
            @submit.prevent="save"
        >
            <FormInput
                v-model="form.data.title"
                label="Title"
                autocomplete="off"
                :maxlength="200"
                :error="form.errors.title"
                required
                autofocus
            />
            <FormSelect
                v-model="moduleValue"
                label="Module"
                :options="options"
                :error="form.errors.course_module_id"
            />
            <FormTextarea
                v-model="form.data.description"
                label="Description"
                :rows="4"
                :maxlength="2000"
                show-count
                :error="form.errors.description"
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
                form="course-document-edit"
                :icon="Save"
                :loading="form.processing"
                :disabled="!form.isDirty"
                >Save changes</AppButton
            >
        </template>
    </AppDrawer>
</template>
