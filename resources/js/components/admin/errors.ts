import { defaultErrorMessage } from '@/api/http';
import { isApiError, type ApiError } from '@/api/types';
import { toastApi } from '@/composables/useToast';

const GENERIC_FORBIDDEN = 'This action is unauthorized.';

/**
 * Human message for a failed admin request. Admin mutations are sent with
 * `silent: true`, so the API's specific explanation (Super Admin protection,
 * privilege escalation, self-action and last-Super-Admin rules, role in use)
 * reaches the user instead of the generic global text.
 */
export function adminErrorMessage(error: unknown): string {
    if (!isApiError(error)) {
        return error instanceof Error && error.message
            ? error.message
            : 'Something went wrong. Please try again.';
    }
    if (error.status === 403) {
        return error.message && error.message !== GENERIC_FORBIDDEN
            ? error.message
            : defaultErrorMessage(403);
    }
    if (error.status === 419 || error.status >= 500) {
        return defaultErrorMessage(error.status);
    }
    const firstField = error.errors
        ? Object.values(error.errors)[0]?.[0]
        : undefined;
    if (error.status === 422 && firstField) {
        return firstField;
    }

    return error.message || defaultErrorMessage(error.status);
}

/** Errors the HTTP layer still handles itself (redirect to login). */
function handledGlobally(error: ApiError): boolean {
    return (
        error.status === 401 ||
        (error.status === 403 && error.code === 'account_inactive')
    );
}

/**
 * useForm only toasts errors the global layer does not announce; with silent
 * admin requests nobody announces 403/419/429/5xx/network failures, so this
 * `onError` hook does. Field validation errors stay inline.
 */
export function toastSilencedError(error: ApiError): void {
    if (handledGlobally(error)) {
        return;
    }
    const silenced =
        error.status === 0 ||
        error.status === 403 ||
        error.status === 419 ||
        error.status === 429 ||
        error.status >= 500;
    if (silenced) {
        toastApi.error(adminErrorMessage(error));
    }
}

/**
 * Wrap an action for useConfirm's `onConfirm`: failures keep the dialog open
 * and show the API's message inline (e.g. "You cannot deactivate your own account.").
 */
export function confirmAction<T>(action: () => Promise<T>): () => Promise<T> {
    return async () => {
        try {
            return await action();
        } catch (error: unknown) {
            if (isApiError(error) && handledGlobally(error)) {
                throw error;
            }
            throw new Error(adminErrorMessage(error), { cause: error });
        }
    };
}
