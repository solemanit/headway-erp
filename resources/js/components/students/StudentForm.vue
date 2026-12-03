<script setup lang="ts">
import {
    ArrowLeft,
    Mail,
    Phone,
    RotateCcw,
    Save,
    SearchX,
    TriangleExclamationPoint,
    UserPlus,
    UserRound,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRouter } from 'vue-router';
import { createStudent, getStudent, updateStudent } from '@/api/students';
import { ApiError, isApiError } from '@/api/types';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import FormDate from '@/components/ui/FormDate.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { BreadcrumbItem } from '@/composables/useBreadcrumbs';
import { useConfirm } from '@/composables/useConfirm';
import { useForm } from '@/composables/useForm';
import { applyDocumentTitle } from '@/router/guards';
import { useSettingsStore } from '@/stores/settings';
import type { StudentProfile } from '@/types/students';
import { toDateString } from '@/utils/format';
import { useStudentSave } from './duplicateConfirmation';
import StudentDuplicateModal from './StudentDuplicateModal.vue';
import StudentMatchList from './StudentMatchList.vue';
import StudentPhotoField from './StudentPhotoField.vue';
import {
    STUDENT_FIELD_LIMITS,
    buildCreatePayload,
    buildUpdatePayload,
    emptyStudentForm,
    studentToForm,
} from './studentPayload';
import { GENDER_OPTIONS, STUDENT_STATUS_OPTIONS } from './studentOptions';
import { useStudentDuplicateCheck } from './useStudentDuplicateCheck';

/**
 * Full-page student form: registration (studentId = null, POST /students) or
 * profile edit (PUT /students/{id}). Sections: personal, contact (with an
 * early duplicate warning), addresses, emergency contact, notes,
 * registration and photo. A 422 possible_duplicate opens a confirmation
 * dialog; confirming resubmits with confirm_duplicate=1. Rendered by
 * StudentCreatePage / StudentEditPage (keyed by id) so the create and edit
 * screens never share state.
 */
const props = withDefaults(defineProps<{ studentId?: number | null }>(), {
    studentId: null,
});

const router = useRouter();
const settings = useSettingsStore();
const { confirm } = useConfirm();

const FORM_ID = 'student-form';

const studentId = computed<number | null>(() =>
    props.studentId !== null && props.studentId > 0 ? props.studentId : null,
);
const isEdit = computed(() => studentId.value !== null);

const today = toDateString(new Date());
const yesterday = (() => {
    const date = new Date();
    date.setDate(date.getDate() - 1);
    return toDateString(date);
})();

/* ---------------- Form state ---------------- */

const form = useForm(emptyStudentForm(today));
const photoFiles = ref<File[]>([]);
const removePhoto = ref(false);
const uploadProgress = ref<number | null>(null);

/* ---------------- Early duplicate warning ---------------- */

const duplicateCheck = useStudentDuplicateCheck({
    excludeId: () => studentId.value,
});

function checkDuplicates(): void {
    duplicateCheck.schedule(form.data);
}

const earlyMatches = computed(() => duplicateCheck.result.value);

/* ---------------- Edit: load the student ---------------- */

const student = shallowRef<StudentProfile | null>(null);
const loading = ref(false);
const loadError = ref<ApiError | null>(null);

let requestId = 0;

async function load(id: number): Promise<void> {
    requestId += 1;
    const current = requestId;
    loading.value = true;
    loadError.value = null;
    try {
        const response = await getStudent(id);
        if (current !== requestId) {
            return;
        }
        student.value = response.data;
        Object.assign(form.data, studentToForm(response.data));
        form.setDefaults();
        form.clearErrors();
        photoFiles.value = [];
        removePhoto.value = false;
        duplicateCheck.clear();
        applyDocumentTitle(
            `Edit ${response.data.name} · Students`,
            settings.instituteName,
        );
    } catch (error: unknown) {
        if (current !== requestId) {
            return;
        }
        student.value = null;
        loadError.value = isApiError(error)
            ? error
            : new ApiError({
                  status: 0,
                  message: 'Unable to load the student. Please try again.',
              });
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}

watch(
    studentId,
    (id) => {
        if (id !== null) {
            void load(id);
        }
    },
    { immediate: true },
);

/* "Same as present address": the permanent address follows the present one. */
watch(
    () => [form.data.same_address, form.data.present_address] as const,
    ([same, present]) => {
        if (same) {
            form.data.permanent_address = present;
        }
    },
);

watch([photoFiles, removePhoto], () => {
    form.clearErrors('photo', 'remove_photo');
});

const emergencyPhoneRequired = computed(
    () => form.data.emergency_contact_name.trim() !== '',
);

/* ---------------- Submit ---------------- */

const { duplicate, save, confirmAndSave } = useStudentSave(
    form,
    (data, confirmDuplicate) => {
        const photo = photoFiles.value[0] ?? null;
        uploadProgress.value = photo ? 0 : null;
        const options = photo
            ? {
                  onUploadProgress: (percent: number) => {
                      uploadProgress.value = percent;
                  },
              }
            : {};
        const id = studentId.value;
        if (id !== null) {
            return updateStudent(
                id,
                buildUpdatePayload(data, {
                    photo,
                    removePhoto: removePhoto.value,
                    confirmDuplicate,
                }),
                options,
            );
        }
        return createStudent(
            buildCreatePayload(data, { photo, confirmDuplicate }),
            options,
        );
    },
);

const isDirty = computed(
    () => form.isDirty || photoFiles.value.length > 0 || removePhoto.value,
);

let bypassGuard = false;

async function finish(saved: StudentProfile | null): Promise<void> {
    uploadProgress.value = null;
    if (!saved) {
        return;
    }
    bypassGuard = true;
    await router.push({ name: 'students.show', params: { id: saved.id } });
}

async function submit(): Promise<void> {
    if (form.processing) {
        return;
    }
    await finish(await save());
}

async function submitConfirmedDuplicate(): Promise<void> {
    await finish(await confirmAndSave());
}

/* ---------------- Leave guard ---------------- */

function confirmDiscard(): boolean | Promise<boolean> {
    if (bypassGuard || !isDirty.value) {
        return true;
    }
    return confirm({
        title: 'Discard unsaved changes?',
        message: isEdit.value
            ? 'Your changes to this student have not been saved.'
            : 'The registration has not been saved. Leave without registering the student?',
        confirmText: 'Discard changes',
        cancelText: 'Keep editing',
        variant: 'warning',
        icon: TriangleExclamationPoint,
    });
}

onBeforeRouteLeave(() => confirmDiscard());
onBeforeRouteUpdate((to, from) =>
    to.params.id === from.params.id ? true : confirmDiscard(),
);

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (isDirty.value && !bypassGuard) {
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('beforeunload', onBeforeUnload));
onBeforeUnmount(() =>
    window.removeEventListener('beforeunload', onBeforeUnload),
);

/* ---------------- Header ---------------- */

const title = computed(() =>
    isEdit.value
        ? student.value
            ? `Edit ${student.value.name}`
            : 'Edit Student'
        : 'Register Student',
);

const breadcrumbs = computed<BreadcrumbItem[]>(() => {
    const trail: BreadcrumbItem[] = [
        { label: 'Dashboard', to: '/' },
        { label: 'Students', to: '/students' },
    ];
    if (isEdit.value && student.value) {
        trail.push({
            label: student.value.name,
            to: `/students/${student.value.id}`,
        });
        trail.push({ label: 'Edit' });
    } else {
        trail.push({ label: isEdit.value ? 'Edit Student' : 'Register' });
    }
    return trail;
});

const backTo = computed(() =>
    studentId.value !== null
        ? { name: 'students.show', params: { id: studentId.value } }
        : { name: 'students.index' },
);

const notFound = computed(() => loadError.value?.status === 404);
const showForm = computed(
    () => !isEdit.value || (student.value !== null && !loading.value),
);
</script>

<template>
    <div>
        <PageHeader
            :title="title"
            :description="
                isEdit
                    ? 'Update the student’s profile. Status changes are made from the profile page.'
                    : 'Fields marked * are required. The student ID is issued automatically.'
            "
            :breadcrumbs="breadcrumbs"
            :back-to="backTo"
            :back-label="isEdit ? 'Back to profile' : 'Back to students'"
        >
            <template v-if="isEdit && student" #meta>
                <span
                    class="font-mono text-sm text-gray-500 dark:text-gray-400"
                    >{{ student.student_code }}</span
                >
            </template>
        </PageHeader>

        <!-- Edit: loading -->
        <div
            v-if="isEdit && loading && !student"
            class="grid grid-cols-1 gap-6 xl:grid-cols-3"
            aria-busy="true"
        >
            <div class="space-y-6 xl:col-span-2">
                <div
                    v-for="card in 3"
                    :key="card"
                    class="space-y-4 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]"
                >
                    <SkeletonBlock class="h-5 w-40" />
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <SkeletonBlock
                            v-for="field in 4"
                            :key="field"
                            class="h-11"
                            rounded="lg"
                        />
                    </div>
                </div>
            </div>
            <SkeletonBlock class="h-72" rounded="xl" />
        </div>

        <!-- Edit: error / not found -->
        <div
            v-else-if="isEdit && loadError && !student"
            class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        >
            <EmptyState
                :icon="notFound ? SearchX : TriangleExclamationPoint"
                :title="
                    notFound
                        ? 'Student not found'
                        : 'Unable to load the student'
                "
                :description="
                    notFound
                        ? 'The student may have been deleted.'
                        : loadError.message
                "
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="ArrowLeft"
                    :to="{ name: 'students.index' }"
                    >All students</AppButton
                >
                <AppButton
                    v-if="!notFound && studentId !== null"
                    size="sm"
                    :icon="RotateCcw"
                    @click="load(studentId)"
                    >Retry</AppButton
                >
            </EmptyState>
        </div>

        <form
            v-else-if="showForm"
            :id="FORM_ID"
            novalidate
            class="grid grid-cols-1 gap-6 xl:grid-cols-3"
            @submit.prevent="submit"
        >
            <div class="min-w-0 space-y-6 xl:col-span-2">
                <!-- Personal -->
                <AppCard
                    title="Personal information"
                    description="As written on the student’s certificates or national ID."
                    heading-level="h2"
                >
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <FormInput
                            v-model="form.data.name"
                            label="Full name"
                            autocomplete="off"
                            :icon="UserRound"
                            :error="form.errors.name"
                            :maxlength="STUDENT_FIELD_LIMITS.name"
                            class="sm:col-span-2"
                            required
                            :autofocus="!isEdit"
                            @blur="checkDuplicates"
                        />
                        <FormInput
                            v-model="form.data.father_name"
                            label="Father’s name"
                            autocomplete="off"
                            :error="form.errors.father_name"
                            :maxlength="STUDENT_FIELD_LIMITS.name"
                            required
                        />
                        <FormInput
                            v-model="form.data.mother_name"
                            label="Mother’s name"
                            autocomplete="off"
                            :error="form.errors.mother_name"
                            :maxlength="STUDENT_FIELD_LIMITS.name"
                            required
                        />
                        <FormSelect
                            v-model="form.data.gender"
                            label="Gender"
                            placeholder="Select gender"
                            :options="GENDER_OPTIONS"
                            :error="form.errors.gender"
                            required
                        />
                        <FormDate
                            v-model="form.data.date_of_birth"
                            label="Date of birth"
                            :max="yesterday"
                            min="1900-01-02"
                            :error="form.errors.date_of_birth"
                        />
                    </div>
                </AppCard>

                <!-- Contact -->
                <AppCard
                    title="Contact"
                    description="The phone number is used for reminders and to find possible duplicates."
                    heading-level="h2"
                >
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <FormInput
                            v-model="form.data.phone"
                            label="Phone"
                            type="tel"
                            inputmode="tel"
                            autocomplete="off"
                            placeholder="01XXXXXXXXX"
                            :icon="Phone"
                            :error="form.errors.phone"
                            :maxlength="STUDENT_FIELD_LIMITS.phone"
                            required
                            @blur="checkDuplicates"
                        />
                        <FormInput
                            v-model="form.data.alt_phone"
                            label="Alternative phone"
                            type="tel"
                            inputmode="tel"
                            autocomplete="off"
                            :icon="Phone"
                            :error="form.errors.alt_phone"
                            :maxlength="STUDENT_FIELD_LIMITS.phone"
                        />
                        <FormInput
                            v-model="form.data.email"
                            label="Email address"
                            type="email"
                            inputmode="email"
                            autocomplete="off"
                            placeholder="student@example.com"
                            :icon="Mail"
                            :error="form.errors.email"
                            :maxlength="STUDENT_FIELD_LIMITS.email"
                            hint="Receipts and payment reminders are emailed here."
                            class="sm:col-span-2"
                            @blur="checkDuplicates"
                        />
                    </div>

                    <AppAlert
                        v-if="earlyMatches"
                        :variant="
                            earlyMatches.requires_confirmation
                                ? 'warning'
                                : 'info'
                        "
                        :title="
                            earlyMatches.requires_confirmation
                                ? 'This student may already be registered'
                                : 'Similar students found'
                        "
                        class="mt-5"
                    >
                        <p class="mb-3">
                            {{
                                earlyMatches.requires_confirmation
                                    ? 'A student with the same name and phone number exists. Saving will ask you to confirm that this is a different person.'
                                    : 'These students share a phone number or email address. Check that you are not registering someone twice.'
                            }}
                        </p>
                        <StudentMatchList
                            :matches="earlyMatches.matches"
                            compact
                        />
                    </AppAlert>
                </AppCard>

                <!-- Addresses -->
                <AppCard title="Addresses" heading-level="h2">
                    <div class="space-y-5">
                        <FormTextarea
                            v-model="form.data.present_address"
                            label="Present address"
                            placeholder="House, road, area, city"
                            :error="form.errors.present_address"
                            :maxlength="STUDENT_FIELD_LIMITS.address"
                            :rows="3"
                        />
                        <FormCheckbox
                            v-model="form.data.same_address"
                            label="Permanent address is the same as the present address"
                        />
                        <FormTextarea
                            v-model="form.data.permanent_address"
                            label="Permanent address"
                            placeholder="Village, post office, upazila, district"
                            :error="form.errors.permanent_address"
                            :maxlength="STUDENT_FIELD_LIMITS.address"
                            :rows="3"
                            :readonly="form.data.same_address"
                            :hint="
                                form.data.same_address
                                    ? 'Copied from the present address.'
                                    : undefined
                            "
                        />
                    </div>
                </AppCard>

                <!-- Emergency contact -->
                <AppCard
                    title="Emergency contact"
                    description="Who to call if something happens during class."
                    heading-level="h2"
                >
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                        <FormInput
                            v-model="form.data.emergency_contact_name"
                            label="Name"
                            autocomplete="off"
                            :error="form.errors.emergency_contact_name"
                            :maxlength="STUDENT_FIELD_LIMITS.name"
                        />
                        <FormInput
                            v-model="form.data.emergency_contact_phone"
                            label="Phone"
                            type="tel"
                            inputmode="tel"
                            autocomplete="off"
                            :icon="Phone"
                            :error="form.errors.emergency_contact_phone"
                            :maxlength="STUDENT_FIELD_LIMITS.phone"
                            :required="emergencyPhoneRequired"
                        />
                        <FormInput
                            v-model="form.data.emergency_contact_relation"
                            label="Relation"
                            autocomplete="off"
                            placeholder="Father, mother, guardian…"
                            :error="form.errors.emergency_contact_relation"
                            :maxlength="STUDENT_FIELD_LIMITS.relation"
                        />
                    </div>
                </AppCard>

                <!-- Notes -->
                <AppCard title="Notes" heading-level="h2">
                    <FormTextarea
                        v-model="form.data.notes"
                        label="Internal notes"
                        placeholder="Referral source, preferred class times, special needs…"
                        hint="Visible to staff only."
                        :error="form.errors.notes"
                        :maxlength="STUDENT_FIELD_LIMITS.notes"
                        :rows="4"
                    />
                </AppCard>
            </div>

            <div class="min-w-0 space-y-6">
                <!-- Registration -->
                <AppCard title="Registration" heading-level="h2">
                    <div class="space-y-5">
                        <FormDate
                            v-model="form.data.registration_date"
                            label="Registration date"
                            :max="today"
                            min="1990-01-02"
                            :hint="
                                isEdit
                                    ? 'Correcting the date does not change the student ID.'
                                    : 'Defaults to today. The year sets the student ID series.'
                            "
                            :error="form.errors.registration_date"
                        />
                        <FormSelect
                            v-if="!isEdit"
                            v-model="form.data.status"
                            label="Status"
                            :options="STUDENT_STATUS_OPTIONS"
                            :error="form.errors.status"
                            hint="Only active students can be enrolled."
                            required
                        />
                        <div v-else-if="student">
                            <p
                                class="mb-1.5 text-sm font-medium text-gray-700 dark:text-gray-400"
                            >
                                Status
                            </p>
                            <StatusBadge
                                :status="student.status"
                                :label="student.status_label"
                            />
                            <p
                                class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400"
                            >
                                Use “Change status” on the profile page.
                            </p>
                        </div>
                    </div>
                </AppCard>

                <!-- Photo -->
                <AppCard title="Photo" heading-level="h2">
                    <StudentPhotoField
                        v-model:file="photoFiles"
                        v-model:remove="removePhoto"
                        :current-url="student?.photo_url ?? null"
                        :name="form.data.name"
                        :progress="uploadProgress"
                        :uploading="form.processing && uploadProgress !== null"
                        :disabled="form.processing"
                        :error="form.errors.photo ?? form.errors.remove_photo"
                    />
                </AppCard>
            </div>

            <div
                class="flex flex-col-reverse gap-3 border-t border-gray-200 pt-5 sm:flex-row sm:justify-end xl:col-span-3 dark:border-gray-800"
            >
                <AppButton
                    variant="outline"
                    :to="backTo"
                    :disabled="form.processing"
                    >Cancel</AppButton
                >
                <AppButton
                    type="submit"
                    :icon="isEdit ? Save : UserPlus"
                    :loading="form.processing"
                    :disabled="isEdit && !isDirty"
                    >{{
                        isEdit ? 'Save changes' : 'Register Student'
                    }}</AppButton
                >
            </div>
        </form>

        <StudentDuplicateModal
            v-model:open="duplicate.state.open"
            :matches="duplicate.state.matches"
            :message="duplicate.state.message"
            :mode="isEdit ? 'update' : 'register'"
            :processing="form.processing"
            @confirm="submitConfirmedDuplicate"
        />
    </div>
</template>
