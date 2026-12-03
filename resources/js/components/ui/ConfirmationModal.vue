<script setup lang="ts">
import {
    CircleCheck,
    CircleQuestionMark,
    TriangleExclamationPoint,
} from '@lucide/vue';
import {
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogOverlay,
    AlertDialogPortal,
    AlertDialogRoot,
    AlertDialogTitle,
} from 'reka-ui';
import { computed, nextTick, ref, watch, type Component } from 'vue';
import {
    acceptConfirm,
    cancelConfirm,
    confirmState,
    setConfirmValue,
    type ConfirmVariant,
    type PromptOptions,
} from '@/composables/useConfirm';
import { cn } from '@/utils/cn';
import type { ButtonVariant } from './types';
import { buttonClasses, inputClasses } from './variants';

/** Global confirmation / prompt dialog driven by useConfirm(). Mounted once in App.vue. */

const request = computed(() => confirmState.request);
const options = computed(() => request.value?.options);
const isPrompt = computed(() => request.value?.mode === 'prompt');
const promptOptions = computed(() =>
    isPrompt.value ? (options.value as PromptOptions) : null,
);
const variant = computed<ConfirmVariant>(
    () => options.value?.variant ?? 'primary',
);

const ICONS: Record<ConfirmVariant, Component> = {
    danger: TriangleExclamationPoint,
    warning: TriangleExclamationPoint,
    primary: CircleQuestionMark,
    success: CircleCheck,
};

const ICON_TONES: Record<ConfirmVariant, string> = {
    danger: 'bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-500',
    warning:
        'bg-warning-50 text-warning-600 dark:bg-warning-500/15 dark:text-orange-400',
    primary:
        'bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400',
    success:
        'bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500',
};

const BUTTON_VARIANTS: Record<ConfirmVariant, ButtonVariant> = {
    danger: 'danger',
    warning: 'primary',
    primary: 'primary',
    success: 'success',
};

const icon = computed(() => options.value?.icon ?? ICONS[variant.value]);
const field = ref<HTMLInputElement | HTMLTextAreaElement | null>(null);

watch(
    () => confirmState.open,
    async (open) => {
        if (open && isPrompt.value) {
            await nextTick();
            field.value?.focus();
        }
    },
);

function onOpenChange(open: boolean): void {
    if (!open) {
        cancelConfirm();
    }
}

function onInput(event: Event): void {
    setConfirmValue(
        (event.target as HTMLInputElement | HTMLTextAreaElement).value,
    );
}

function preventWhileProcessing(event: Event): void {
    if (confirmState.processing) {
        event.preventDefault();
    }
}

/** Submit (button or Enter): the dialog stays open while an async onConfirm runs. */
async function onAccept(): Promise<void> {
    await acceptConfirm();
}
</script>

<template>
    <AlertDialogRoot :open="confirmState.open" @update:open="onOpenChange">
        <AlertDialogPortal>
            <AlertDialogOverlay
                class="fixed inset-0 z-[99998] bg-gray-900/50 backdrop-blur-[2px] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <AlertDialogContent
                v-if="options"
                class="fixed top-1/2 left-1/2 z-[99999] w-[calc(100vw-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-gray-200 bg-white p-6 shadow-theme-xl outline-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 dark:border-gray-800 dark:bg-gray-900"
                @escape-key-down="preventWhileProcessing"
            >
                <form @submit.prevent="onAccept">
                    <div
                        class="flex flex-col items-center text-center sm:flex-row sm:items-start sm:text-left"
                    >
                        <span
                            :class="
                                cn(
                                    'mb-4 flex size-12 shrink-0 items-center justify-center rounded-full sm:mr-4 sm:mb-0',
                                    ICON_TONES[variant],
                                )
                            "
                            aria-hidden="true"
                        >
                            <component :is="icon" class="size-6" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <AlertDialogTitle
                                class="text-lg font-semibold text-gray-800 dark:text-white/90"
                            >
                                {{ options.title }}
                            </AlertDialogTitle>
                            <AlertDialogDescription
                                v-if="options.message"
                                class="mt-2 text-sm whitespace-pre-line text-gray-500 dark:text-gray-400"
                            >
                                {{ options.message }}
                            </AlertDialogDescription>
                        </div>
                    </div>

                    <div v-if="promptOptions" class="mt-5">
                        <label
                            for="confirm-prompt-input"
                            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400"
                        >
                            {{ promptOptions.inputLabel }}
                            <span
                                v-if="promptOptions.required"
                                class="ml-0.5 text-error-500"
                                aria-hidden="true"
                                >*</span
                            >
                        </label>
                        <textarea
                            v-if="promptOptions.inputType === 'textarea'"
                            id="confirm-prompt-input"
                            ref="field"
                            :value="confirmState.value"
                            rows="3"
                            :placeholder="promptOptions.placeholder"
                            :maxlength="promptOptions.maxLength"
                            :disabled="confirmState.processing"
                            :aria-invalid="
                                confirmState.error ? 'true' : undefined
                            "
                            :aria-describedby="
                                confirmState.error
                                    ? 'confirm-prompt-error'
                                    : undefined
                            "
                            :class="
                                cn(
                                    inputClasses(!!confirmState.error),
                                    'h-auto resize-y',
                                )
                            "
                            @input="onInput"
                        />
                        <input
                            v-else
                            id="confirm-prompt-input"
                            ref="field"
                            :value="confirmState.value"
                            :type="
                                promptOptions.inputType === 'password'
                                    ? 'password'
                                    : 'text'
                            "
                            :autocomplete="
                                promptOptions.inputType === 'password'
                                    ? 'current-password'
                                    : 'off'
                            "
                            :placeholder="promptOptions.placeholder"
                            :maxlength="promptOptions.maxLength"
                            :disabled="confirmState.processing"
                            :aria-invalid="
                                confirmState.error ? 'true' : undefined
                            "
                            :aria-describedby="
                                confirmState.error
                                    ? 'confirm-prompt-error'
                                    : undefined
                            "
                            :class="inputClasses(!!confirmState.error)"
                            @input="onInput"
                        />
                    </div>

                    <p
                        v-if="confirmState.error"
                        id="confirm-prompt-error"
                        class="mt-3 text-sm text-error-600 dark:text-error-400"
                        role="alert"
                    >
                        {{ confirmState.error }}
                    </p>

                    <div
                        class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    >
                        <AlertDialogCancel
                            :disabled="confirmState.processing"
                            :class="buttonClasses({ variant: 'outline' })"
                        >
                            {{ options.cancelText ?? 'Cancel' }}
                        </AlertDialogCancel>
                        <button
                            type="submit"
                            :disabled="confirmState.processing"
                            :aria-busy="
                                confirmState.processing ? 'true' : undefined
                            "
                            :class="
                                buttonClasses({
                                    variant: BUTTON_VARIANTS[variant],
                                })
                            "
                            data-testid="confirm-accept"
                        >
                            <svg
                                v-if="confirmState.processing"
                                class="size-4 animate-spin"
                                viewBox="0 0 24 24"
                                fill="none"
                                aria-hidden="true"
                            >
                                <circle
                                    cx="12"
                                    cy="12"
                                    r="10"
                                    stroke="currentColor"
                                    stroke-opacity="0.25"
                                    stroke-width="4"
                                />
                                <path
                                    d="M22 12a10 10 0 0 0-10-10"
                                    stroke="currentColor"
                                    stroke-width="4"
                                    stroke-linecap="round"
                                />
                            </svg>
                            {{ options.confirmText ?? 'Confirm' }}
                        </button>
                    </div>
                </form>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>
