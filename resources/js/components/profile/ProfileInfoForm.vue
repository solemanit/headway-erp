<script setup lang="ts">
import { Camera, Mail, Phone, Save, UserRound, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { updateProfile, uploadAvatar } from '@/api/auth';
import { isApiError } from '@/api/types';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useForm } from '@/composables/useForm';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import { formatDateTime } from '@/utils/format';
import { validateFile } from '@/utils/files';

const AVATAR_ACCEPT = '.jpg,.jpeg,.png,.webp';
const AVATAR_MAX_MB = 2;

const auth = useAuthStore();
const toast = useToast();

const form = useForm({
    name: auth.user?.name ?? '',
    email: auth.user?.email ?? '',
    phone: auth.user?.phone ?? '',
    current_password: '',
});

const emailChanged = computed(
    () =>
        form.data.email.trim().toLowerCase() !==
        (auth.user?.email ?? '').toLowerCase(),
);

async function save(): Promise<void> {
    await form.submit(
        (data) =>
            updateProfile({
                name: data.name.trim(),
                email: data.email.trim(),
                phone: data.phone.trim() === '' ? null : data.phone.trim(),
                ...(emailChanged.value
                    ? { current_password: data.current_password }
                    : {}),
            }),
        {
            onSuccess: (response) => {
                if (response.data) {
                    auth.setUser(response.data);
                }
                form.data.current_password = '';
                form.setDefaults({
                    name: form.data.name,
                    email: form.data.email,
                    phone: form.data.phone,
                    current_password: '',
                });
            },
        },
    );
}

/* ---------------- Avatar ---------------- */

const fileInput = ref<HTMLInputElement | null>(null);
const pendingFile = ref<File | null>(null);
const previewUrl = ref<string | null>(null);
const avatarError = ref<string | null>(null);
const uploadProgress = ref<number | null>(null);

function clearPreview(): void {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
    previewUrl.value = null;
    pendingFile.value = null;
}

function choose(): void {
    fileInput.value?.click();
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    target.value = '';
    avatarError.value = null;
    if (!file) {
        return;
    }
    const problem = validateFile(file, {
        accept: AVATAR_ACCEPT,
        maxSizeMb: AVATAR_MAX_MB,
    });
    if (problem) {
        avatarError.value = problem;
        return;
    }
    clearPreview();
    pendingFile.value = file;
    previewUrl.value = URL.createObjectURL(file);
}

async function upload(): Promise<void> {
    if (!pendingFile.value || uploadProgress.value !== null) {
        return;
    }
    avatarError.value = null;
    uploadProgress.value = 0;
    try {
        const response = await uploadAvatar(pendingFile.value, (percent) => {
            uploadProgress.value = percent;
        });
        if (response.data) {
            auth.setUser(response.data);
        }
        toast.success(response.message ?? 'Profile picture updated.');
        clearPreview();
    } catch (error: unknown) {
        if (isApiError(error)) {
            avatarError.value =
                error.fieldError('avatar') ??
                (error.status === 422 ? error.message : null);
        }
    } finally {
        uploadProgress.value = null;
    }
}

onBeforeUnmount(clearPreview);
</script>

<template>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <AppCard
            title="Profile picture"
            description="JPG, PNG or WebP, up to 2 MB."
        >
            <div class="flex flex-col items-center text-center">
                <AppAvatar
                    :src="previewUrl ?? auth.user?.avatar_url"
                    :name="auth.user?.name"
                    size="xl"
                    class="size-28 text-3xl"
                />
                <p
                    class="mt-4 text-base font-semibold text-gray-800 dark:text-white/90"
                >
                    {{ auth.user?.name }}
                </p>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ auth.roles.join(', ') || 'No role assigned' }}
                </p>
                <p
                    v-if="auth.user?.last_login_at"
                    class="mt-1 text-theme-xs text-gray-400 dark:text-gray-500"
                >
                    Last sign-in {{ formatDateTime(auth.user.last_login_at) }}
                </p>

                <input
                    ref="fileInput"
                    type="file"
                    class="sr-only"
                    tabindex="-1"
                    :accept="AVATAR_ACCEPT"
                    aria-hidden="true"
                    @change="onFileChange"
                />

                <div
                    v-if="pendingFile"
                    class="mt-5 flex w-full flex-col gap-2 sm:flex-row sm:justify-center"
                >
                    <AppButton
                        :icon="Save"
                        :loading="uploadProgress !== null"
                        @click="upload"
                    >
                        {{
                            uploadProgress !== null
                                ? `Uploading ${uploadProgress}%`
                                : 'Save picture'
                        }}
                    </AppButton>
                    <AppButton
                        variant="outline"
                        :icon="X"
                        :disabled="uploadProgress !== null"
                        @click="clearPreview"
                        >Cancel</AppButton
                    >
                </div>
                <AppButton
                    v-else
                    class="mt-5"
                    variant="outline"
                    :icon="Camera"
                    @click="choose"
                    >Change picture</AppButton
                >

                <p
                    v-if="avatarError"
                    class="mt-3 text-theme-xs text-error-500"
                    role="alert"
                >
                    {{ avatarError }}
                </p>
            </div>
        </AppCard>

        <AppCard
            title="Personal information"
            description="Your name and contact details."
            class="xl:col-span-2"
        >
            <form
                class="grid grid-cols-1 gap-5 sm:grid-cols-2"
                novalidate
                @submit.prevent="save"
            >
                <FormInput
                    v-model="form.data.name"
                    label="Full name"
                    autocomplete="name"
                    :icon="UserRound"
                    :error="form.errors.name"
                    :maxlength="150"
                    required
                    class="sm:col-span-2"
                />
                <FormInput
                    v-model="form.data.email"
                    label="Email address"
                    type="email"
                    autocomplete="email"
                    :icon="Mail"
                    :error="form.errors.email"
                    required
                />
                <FormInput
                    v-model="form.data.phone"
                    label="Phone"
                    type="tel"
                    autocomplete="tel"
                    :icon="Phone"
                    :error="form.errors.phone"
                    :maxlength="30"
                    placeholder="+880 1XXX-XXXXXX"
                />
                <FormInput
                    v-if="emailChanged"
                    v-model="form.data.current_password"
                    label="Current password"
                    type="password"
                    autocomplete="current-password"
                    hint="Required to confirm a change of email address."
                    :error="form.errors.current_password"
                    required
                    class="sm:col-span-2"
                />
                <div class="flex justify-end gap-3 sm:col-span-2">
                    <AppButton
                        variant="outline"
                        :disabled="!form.isDirty || form.processing"
                        @click="form.reset()"
                    >
                        Discard changes
                    </AppButton>
                    <AppButton
                        type="submit"
                        :icon="Save"
                        :loading="form.processing"
                        :disabled="!form.isDirty"
                    >
                        Save changes
                    </AppButton>
                </div>
            </form>
        </AppCard>
    </div>
</template>
