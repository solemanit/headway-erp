<script setup lang="ts">
import { CalendarDays, Camera, Mail, Phone } from '@lucide/vue';
import { ref } from 'vue';
import { uploadStudentPhoto } from '@/api/students';
import { isApiError } from '@/api/types';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useToast } from '@/composables/useToast';
import type { StudentProfile } from '@/types/students';
import { validateFile } from '@/utils/files';
import { formatDate } from '@/utils/format';

/**
 * Profile page header: photo (replaceable in place with students.edit via
 * POST /students/{id}/photo), name, student ID, status, contact details and
 * an `actions` slot for the page's buttons.
 */
const props = defineProps<{ student: StudentProfile }>();
const emit = defineEmits<{ updated: [student: StudentProfile] }>();

defineSlots<{ actions?(): unknown }>();

const ACCEPT = '.jpg,.jpeg,.png,.webp';

const toast = useToast();
const input = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const progress = ref(0);

function choosePhoto(): void {
    if (!uploading.value) {
        input.value?.click();
    }
}

/** Errors the HTTP layer already announces (avoid double toasts). */
function announcedGlobally(status: number): boolean {
    return (
        status === 0 ||
        status === 401 ||
        status === 403 ||
        status === 419 ||
        status === 429 ||
        status >= 500
    );
}

async function onFileChange(event: Event): Promise<void> {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    target.value = '';
    if (!file || uploading.value) {
        return;
    }
    const invalid = validateFile(file, { accept: ACCEPT });
    if (invalid) {
        toast.error(invalid);
        return;
    }
    uploading.value = true;
    progress.value = 0;
    try {
        const response = await uploadStudentPhoto(
            props.student.id,
            file,
            (percent) => {
                progress.value = percent;
            },
        );
        toast.success(response.message ?? 'Photo uploaded successfully.');
        emit('updated', response.data);
    } catch (error: unknown) {
        if (!isApiError(error)) {
            toast.error('The photo could not be uploaded. Please try again.');
        } else if (!announcedGlobally(error.status)) {
            toast.error(error.fieldError('photo') ?? error.message);
        }
    } finally {
        uploading.value = false;
    }
}
</script>

<template>
    <div
        class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/[0.03]"
    >
        <div
            class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex min-w-0 items-center gap-4 sm:gap-5">
                <div class="relative shrink-0">
                    <AppAvatar
                        :src="student.photo_url"
                        :name="student.name"
                        size="xl"
                        class="sm:size-24"
                    />
                    <div
                        v-if="uploading"
                        class="absolute inset-0 flex items-center justify-center rounded-full bg-gray-900/60 text-theme-xs font-semibold text-white"
                        role="progressbar"
                        :aria-valuenow="progress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Photo upload progress"
                    >
                        {{ progress }}%
                    </div>
                    <template v-if="student.can.edit">
                        <button
                            type="button"
                            class="no-print absolute -right-1 -bottom-1 flex size-8 items-center justify-center rounded-full border-2 border-white bg-brand-500 text-white shadow-theme-xs transition-colors hover:bg-brand-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-900"
                            :aria-label="
                                student.photo_url
                                    ? 'Replace photo'
                                    : 'Upload photo'
                            "
                            :title="
                                student.photo_url
                                    ? 'Replace photo'
                                    : 'Upload photo'
                            "
                            :disabled="uploading"
                            @click="choosePhoto"
                        >
                            <Camera class="size-4" aria-hidden="true" />
                        </button>
                        <input
                            ref="input"
                            type="file"
                            :accept="ACCEPT"
                            class="sr-only"
                            tabindex="-1"
                            aria-hidden="true"
                            @change="onFileChange"
                        />
                    </template>
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1
                            class="text-xl font-semibold break-words text-gray-800 sm:text-2xl dark:text-white/90"
                        >
                            {{ student.name }}
                        </h1>
                        <StatusBadge
                            :status="student.status"
                            :label="student.status_label"
                        />
                    </div>
                    <p
                        class="mt-1 font-mono text-sm text-gray-600 dark:text-gray-300"
                    >
                        {{ student.student_code }}
                    </p>
                    <ul
                        class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400"
                    >
                        <li class="inline-flex items-center gap-1.5">
                            <Phone class="size-4 shrink-0" aria-hidden="true" />
                            <span class="sr-only">Phone:</span>
                            {{ student.phone }}
                        </li>
                        <li
                            v-if="student.email"
                            class="inline-flex min-w-0 items-center gap-1.5"
                        >
                            <Mail class="size-4 shrink-0" aria-hidden="true" />
                            <span class="sr-only">Email:</span>
                            <span class="truncate">{{ student.email }}</span>
                        </li>
                        <li class="inline-flex items-center gap-1.5">
                            <CalendarDays
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Registered
                            {{ formatDate(student.registration_date) }}
                        </li>
                    </ul>
                </div>
            </div>

            <div
                v-if="$slots.actions"
                class="no-print flex flex-wrap items-center gap-2 lg:justify-end"
            >
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>
