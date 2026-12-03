import {
    computed,
    nextTick,
    reactive,
    ref,
    toRaw,
    watch,
    type UnwrapRef,
} from 'vue';
import { isApiError, type ApiError, type ValidationErrors } from '@/api/types';
import { toastApi } from './useToast';

export interface SubmitOptions<R> {
    onSuccess?: (result: R) => void | Promise<void>;
    onError?: (error: ApiError) => void;
    onFinish?: () => void;
    /**
     * Success toast. Defaults to the API envelope `message` (when present);
     * a function receives the result; `false` disables it.
     */
    successMessage?:
        | string
        | false
        | ((result: R) => string | null | undefined);
    /**
     * Toast for errors the global HTTP layer does not already announce
     * (business-rule 422, 404, 409). `false` disables it. Field validation
     * errors are shown inline and the first invalid field is focused instead.
     */
    errorMessage?: string | false;
    /** Reset the data to its defaults after success. */
    resetOnSuccess?: boolean;
}

export interface UseFormOptions {
    /** Remove a field's error as soon as its value changes (default true). */
    clearErrorsOnChange?: boolean;
    /** Move focus to the first invalid control after a 422 (default true). */
    focusFirstError?: boolean;
}

/**
 * Reactive form object — use it directly in templates (form.errors.email,
 * form.processing). Do not destructure it (that breaks reactivity).
 */
export interface UseForm<T extends object> {
    data: UnwrapRef<T>;
    errors: ValidationErrors;
    processing: boolean;
    recentlySuccessful: boolean;
    readonly isDirty: boolean;
    readonly hasErrors: boolean;
    /** First message for a field (dot notation for nested keys). */
    error: (field: string) => string | undefined;
    submit: <R>(
        handler: (data: UnwrapRef<T>) => Promise<R>,
        options?: SubmitOptions<R>,
    ) => Promise<R | undefined>;
    reset: (...fields: string[]) => void;
    setErrors: (errors: ValidationErrors) => void;
    clearErrors: (...fields: string[]) => void;
    /** Replace the defaults used by reset() (e.g. after loading a record). */
    setDefaults: (values?: Partial<T>) => void;
}

/** Deep-copies plain objects/arrays/dates; keeps Files, Blobs and class instances by reference. */
function clone<V>(value: V): V {
    const raw = toRaw(value) as unknown;
    if (Array.isArray(raw)) {
        return raw.map((item: unknown) => clone(item)) as V;
    }
    if (raw instanceof Date) {
        return new Date(raw.getTime()) as V;
    }
    if (
        raw !== null &&
        typeof raw === 'object' &&
        Object.getPrototypeOf(raw) === Object.prototype
    ) {
        const copy: Record<string, unknown> = {};
        for (const [key, item] of Object.entries(
            raw as Record<string, unknown>,
        )) {
            copy[key] = clone(item);
        }
        return copy as V;
    }

    return raw as V;
}

function envelopeMessage(result: unknown): string | null {
    if (result && typeof result === 'object' && 'message' in result) {
        const message = (result as { message: unknown }).message;
        return typeof message === 'string' && message.trim() !== ''
            ? message
            : null;
    }

    return null;
}

/** Errors the HTTP interceptor already toasts globally (avoid double toasts). */
function isGloballyHandled(error: ApiError): boolean {
    return (
        error.status === 0 ||
        error.status === 401 ||
        error.status === 403 ||
        error.status === 419 ||
        error.status === 429 ||
        error.status >= 500
    );
}

/**
 * Form state helper: reactive data, server validation errors (422 → per-field),
 * double-submit protection and success/error toasts.
 *
 * const form = useForm({ name: '', email: '' });
 * await form.submit((data) => api.createUser(data), { onSuccess: () => router.push(...) });
 */
export function useForm<T extends object>(
    initial: T,
    options: UseFormOptions = {},
): UseForm<T> {
    let defaults = clone(initial);
    const data = reactive(clone(initial)) as UnwrapRef<T>;
    const errors = ref<ValidationErrors>({});
    const processing = ref(false);
    const recentlySuccessful = ref(false);
    let successTimer: ReturnType<typeof setTimeout> | undefined;

    const isDirty = computed(
        () => JSON.stringify(data) !== JSON.stringify(defaults),
    );
    const hasErrors = computed(() => Object.keys(errors.value).length > 0);

    function clearErrors(...fields: string[]): void {
        if (fields.length === 0) {
            errors.value = {};
            return;
        }
        const next: ValidationErrors = {};
        for (const [key, messages] of Object.entries(errors.value)) {
            const matches = fields.some(
                (field) => key === field || key.startsWith(`${field}.`),
            );
            if (!matches) {
                next[key] = messages;
            }
        }
        errors.value = next;
    }

    function setErrors(next: ValidationErrors): void {
        errors.value = { ...next };
    }

    function error(field: string): string | undefined {
        return errors.value[field]?.[0];
    }

    function reset(...fields: string[]): void {
        const source = clone(defaults) as Record<string, unknown>;
        const target = data as Record<string, unknown>;
        const keys = fields.length > 0 ? fields : Object.keys(source);
        for (const key of keys) {
            target[key] = source[key];
        }
        clearErrors(...fields);
    }

    function setDefaults(values?: Partial<T>): void {
        defaults = values
            ? { ...defaults, ...clone(values) }
            : (clone(data) as T);
    }

    if (options.clearErrorsOnChange !== false) {
        for (const key of Object.keys(initial)) {
            watch(
                () => (data as Record<string, unknown>)[key],
                () => {
                    if (
                        Object.keys(errors.value).some(
                            (field) =>
                                field === key || field.startsWith(`${key}.`),
                        )
                    ) {
                        clearErrors(key);
                    }
                },
                { deep: true },
            );
        }
    }

    async function focusFirstInvalidControl(): Promise<void> {
        if (
            options.focusFirstError === false ||
            typeof document === 'undefined'
        ) {
            return;
        }
        await nextTick();
        const invalid = document.querySelector<HTMLElement>(
            '[aria-invalid="true"]',
        );
        invalid?.focus({ preventScroll: false });
    }

    async function submit<R>(
        handler: (payload: UnwrapRef<T>) => Promise<R>,
        submitOptions: SubmitOptions<R> = {},
    ): Promise<R | undefined> {
        if (processing.value) {
            return undefined;
        }
        processing.value = true;
        recentlySuccessful.value = false;
        clearErrors();

        try {
            const result = await handler(data);

            const message =
                submitOptions.successMessage === false
                    ? null
                    : typeof submitOptions.successMessage === 'function'
                      ? submitOptions.successMessage(result)
                      : (submitOptions.successMessage ??
                        envelopeMessage(result));
            if (message) {
                toastApi.success(message);
            }
            if (submitOptions.resetOnSuccess) {
                reset();
            }
            recentlySuccessful.value = true;
            clearTimeout(successTimer);
            successTimer = setTimeout(() => {
                recentlySuccessful.value = false;
            }, 2000);
            await submitOptions.onSuccess?.(result);

            return result;
        } catch (caught: unknown) {
            if (!isApiError(caught)) {
                throw caught;
            }
            if (caught.isValidation && caught.errors) {
                setErrors(caught.errors);
                void focusFirstInvalidControl();
                if (submitOptions.errorMessage) {
                    toastApi.error(submitOptions.errorMessage);
                }
            } else if (
                submitOptions.errorMessage !== false &&
                !isGloballyHandled(caught)
            ) {
                toastApi.error(submitOptions.errorMessage ?? caught.message);
            }
            submitOptions.onError?.(caught);

            return undefined;
        } finally {
            processing.value = false;
            submitOptions.onFinish?.();
        }
    }

    return reactive({
        data,
        errors,
        processing,
        recentlySuccessful,
        isDirty,
        hasErrors,
        error,
        submit,
        reset,
        setErrors,
        clearErrors,
        setDefaults,
    }) as UseForm<T>;
}
