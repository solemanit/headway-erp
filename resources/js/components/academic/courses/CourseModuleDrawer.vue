<script setup lang="ts">
import { Plus, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { createCourseModule, updateCourseModule } from '@/api/academic';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import { useForm } from '@/composables/useForm';
import type { CourseModule } from '@/types/academic';

/** Add a module to a course (appended last) or edit one. */
const props = withDefaults(
    defineProps<{
        courseId: number;
        /** null = add a new module. */
        module?: CourseModule | null;
        /** Position the new module will get (for the description). */
        nextPosition?: number;
    }>(),
    { module: null, nextPosition: 1 },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [module: CourseModule] }>();

const isEdit = computed(() => props.module !== null);
const formId = computed(() =>
    props.module ? `module-edit-${props.module.id}` : 'module-create',
);

const form = useForm({
    title: '',
    description: '',
    duration_hours: null as number | null,
});

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        const module = props.module;
        form.data.title = module?.title ?? '';
        form.data.description = module?.description ?? '';
        const hours = module?.duration_hours ?? null;
        form.data.duration_hours = hours === null ? null : Number(hours);
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

const durationHours = computed({
    get: () => form.data.duration_hours,
    set: (value: string | number | null | undefined) => {
        const number =
            value === null || value === undefined || value === ''
                ? null
                : Number(value);
        form.data.duration_hours =
            number === null || !Number.isFinite(number) ? null : number;
    },
});

async function save(): Promise<void> {
    if (form.processing) {
        return;
    }
    const module = props.module;
    const result = await form.submit((data) => {
        const description = data.description.trim();
        const payload = {
            title: data.title.trim().replace(/\s+/g, ' '),
            description: description === '' ? null : description,
            duration_hours:
                data.duration_hours === null
                    ? null
                    : String(data.duration_hours),
        };
        return module
            ? updateCourseModule(props.courseId, module.id, payload)
            : createCourseModule(props.courseId, payload);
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
        :title="isEdit ? 'Edit module' : 'Add module'"
        :description="
            isEdit
                ? `Module ${module?.sort_order ?? ''} of the syllabus.`
                : `The new module becomes number ${nextPosition}. Reorder modules from the list.`
        "
        size="md"
        :persistent="form.processing"
    >
        <form :id="formId" class="space-y-5" novalidate @submit.prevent="save">
            <FormInput
                v-model="form.data.title"
                label="Title"
                placeholder="e.g. HTML & CSS Fundamentals"
                autocomplete="off"
                :maxlength="200"
                :error="form.errors.title"
                required
                autofocus
            />
            <FormInput
                v-model="durationHours"
                type="number"
                label="Duration (hours)"
                placeholder="e.g. 12"
                inputmode="decimal"
                :min="0"
                :max="9999.99"
                :step="0.5"
                :error="form.errors.duration_hours"
                hint="Optional. Teaching hours for this module."
            />
            <FormTextarea
                v-model="form.data.description"
                label="Description"
                placeholder="Topics covered, outcomes, assignments…"
                :rows="6"
                :maxlength="5000"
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
                :form="formId"
                :icon="isEdit ? Save : Plus"
                :loading="form.processing"
                :disabled="isEdit && !form.isDirty"
            >
                {{ isEdit ? 'Save changes' : 'Add module' }}
            </AppButton>
        </template>
    </AppDrawer>
</template>
