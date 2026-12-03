import { reactive, readonly } from 'vue';
import type { Component } from 'vue';
import { isApiError } from '@/api/types';

export type ConfirmVariant = 'danger' | 'warning' | 'primary' | 'success';

export interface ConfirmOptions {
    title: string;
    message?: string;
    confirmText?: string;
    cancelText?: string;
    variant?: ConfirmVariant;
    /** Lucide icon component shown in the header circle. */
    icon?: Component;
    /**
     * Optional async action run when the user confirms. The modal stays open
     * with a loading button until it settles; if it throws, the modal stays
     * open and shows the error, so the user can retry or cancel.
     */
    onConfirm?: () => Promise<unknown>;
}

export interface PromptOptions extends Omit<ConfirmOptions, 'onConfirm'> {
    inputLabel: string;
    placeholder?: string;
    inputType?: 'text' | 'password' | 'textarea';
    required?: boolean;
    minLength?: number;
    maxLength?: number;
    initialValue?: string;
    /** Name of the server validation field whose 422 message is shown under the input. */
    errorField?: string;
    onConfirm?: (value: string) => Promise<unknown>;
}

interface ConfirmRequest {
    id: number;
    mode: 'confirm' | 'prompt';
    options: ConfirmOptions | PromptOptions;
    resolve: (value: boolean | string | null) => void;
}

interface ConfirmState {
    open: boolean;
    processing: boolean;
    error: string | null;
    value: string;
    request: ConfirmRequest | null;
}

const state = reactive<ConfirmState>({
    open: false,
    processing: false,
    error: null,
    value: '',
    request: null,
});

let sequence = 0;

/** Read-only view of the dialog state for ConfirmationModal. */
export const confirmState = readonly(state);

function open(
    mode: ConfirmRequest['mode'],
    options: ConfirmOptions | PromptOptions,
): Promise<boolean | string | null> {
    // A newer request supersedes one still waiting for an answer.
    if (state.request) {
        const previous = state.request;
        previous.resolve(previous.mode === 'prompt' ? null : false);
    }

    return new Promise((resolve) => {
        sequence += 1;
        state.request = { id: sequence, mode, options, resolve };
        state.value =
            mode === 'prompt'
                ? ((options as PromptOptions).initialValue ?? '')
                : '';
        state.error = null;
        state.processing = false;
        state.open = true;
    });
}

function finish(result: boolean | string | null): void {
    const request = state.request;
    state.open = false;
    state.processing = false;
    state.request = null;
    request?.resolve(result);
}

/** Update the prompt input (used by ConfirmationModal). */
export function setConfirmValue(value: string): void {
    state.value = value;
    state.error = null;
}

/** Cancel / dismiss the current dialog. */
export function cancelConfirm(): void {
    if (state.processing || !state.request) {
        return;
    }
    finish(state.request.mode === 'prompt' ? null : false);
}

function validatePrompt(options: PromptOptions, value: string): string | null {
    const trimmed = value.trim();
    if (options.required && trimmed === '') {
        return `${options.inputLabel} is required.`;
    }
    if (
        options.minLength &&
        trimmed.length > 0 &&
        trimmed.length < options.minLength
    ) {
        return `${options.inputLabel} must be at least ${options.minLength} characters.`;
    }
    if (options.maxLength && trimmed.length > options.maxLength) {
        return `${options.inputLabel} may not be greater than ${options.maxLength} characters.`;
    }

    return null;
}

/** Accept the current dialog (runs onConfirm when provided). */
export async function acceptConfirm(): Promise<void> {
    const request = state.request;
    if (!request || state.processing) {
        return;
    }

    if (request.mode === 'prompt') {
        const options = request.options as PromptOptions;
        const value =
            options.inputType === 'password' ? state.value : state.value.trim();
        const validation = validatePrompt(options, state.value);
        if (validation) {
            state.error = validation;
            return;
        }
        if (options.onConfirm) {
            state.processing = true;
            state.error = null;
            try {
                await options.onConfirm(value);
            } catch (error: unknown) {
                if (state.request?.id === request.id) {
                    state.processing = false;
                    state.error = errorText(error, options.errorField);
                }
                return;
            }
        }
        if (state.request?.id === request.id) {
            finish(value);
        }
        return;
    }

    const options = request.options as ConfirmOptions;
    if (options.onConfirm) {
        state.processing = true;
        state.error = null;
        try {
            await options.onConfirm();
        } catch (error: unknown) {
            if (state.request?.id === request.id) {
                state.processing = false;
                state.error = errorText(error);
            }
            return;
        }
    }
    if (state.request?.id === request.id) {
        finish(true);
    }
}

function errorText(error: unknown, field?: string): string {
    if (isApiError(error)) {
        if (field && error.fieldError(field)) {
            return error.fieldError(field) as string;
        }
        const firstField = error.errors
            ? Object.values(error.errors)[0]?.[0]
            : undefined;
        return firstField ?? error.message;
    }

    return error instanceof Error
        ? error.message
        : 'Something went wrong. Please try again.';
}

export interface UseConfirm {
    /** Resolves true when confirmed (and onConfirm succeeded), false otherwise. */
    confirm: (options: ConfirmOptions) => Promise<boolean>;
    /** Asks for a value (e.g. a reason or password). Resolves the value, or null when cancelled. */
    prompt: (options: PromptOptions) => Promise<string | null>;
}

export function useConfirm(): UseConfirm {
    return {
        confirm: (options) =>
            open('confirm', options).then((result) => result === true),
        prompt: (options) =>
            open('prompt', options).then((result) =>
                typeof result === 'string' ? result : null,
            ),
    };
}
