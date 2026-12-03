<script setup lang="ts">
import { Plus, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { createCourseCategory, updateCourseCategory } from '@/api/academic';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSwitch from '@/components/ui/FormSwitch.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import { useForm } from '@/composables/useForm';
import type { CourseCategory } from '@/types/academic';

/** Create or edit a course category (name, description, active flag). */
const props = withDefaults(
    defineProps<{
        /** null = create a new category. */
        category?: CourseCategory | null;
    }>(),
    { category: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [category: CourseCategory] }>();

const isEdit = computed(() => props.category !== null);
const formId = computed(() =>
    props.category ? `category-edit-${props.category.id}` : 'category-create',
);

const form = useForm({
    name: '',
    description: '',
    is_active: true,
});

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        const category = props.category;
        form.data.name = category?.name ?? '';
        form.data.description = category?.description ?? '';
        form.data.is_active = category?.is_active ?? true;
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

async function save(): Promise<void> {
    if (form.processing) {
        return;
    }
    const category = props.category;
    const result = await form.submit((data) => {
        const description = data.description.trim();
        const payload = {
            name: data.name.trim().replace(/\s+/g, ' '),
            description: description === '' ? null : description,
            is_active: data.is_active,
        };
        return category
            ? updateCourseCategory(category.id, payload)
            : createCourseCategory(payload);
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
        :title="isEdit ? 'Edit category' : 'New category'"
        :description="
            isEdit
                ? 'Renaming a category also updates its URL slug.'
                : 'Group related courses, e.g. “Web Development” or “Graphic Design”.'
        "
        size="md"
        :persistent="form.processing"
    >
        <form :id="formId" class="space-y-5" novalidate @submit.prevent="save">
            <FormInput
                v-model="form.data.name"
                label="Name"
                placeholder="e.g. Web Development"
                autocomplete="off"
                :maxlength="100"
                :error="form.errors.name"
                required
                autofocus
            />
            <FormTextarea
                v-model="form.data.description"
                label="Description"
                placeholder="What kind of courses belong here?"
                :rows="4"
                :maxlength="2000"
                show-count
                :error="form.errors.description"
            />
            <FormSwitch
                v-model="form.data.is_active"
                label="Active"
                description="Inactive categories are not offered on course forms. Courses already in the category keep it."
                :error="form.errors.is_active"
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
                {{ isEdit ? 'Save changes' : 'Create category' }}
            </AppButton>
        </template>
    </AppDrawer>
</template>
