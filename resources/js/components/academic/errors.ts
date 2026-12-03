import { isApiError, type ApiError } from '@/api/types';

const FALLBACK = 'Something went wrong. Please try again.';

/**
 * Human message for a failed academic request: the first field message for
 * validation errors, otherwise the API's own message (business rules such as
 * "This category has 3 courses…" arrive as 409/422 messages).
 */
export function academicErrorMessage(
    error: unknown,
    fallback: string = FALLBACK,
): string {
    if (isApiError(error)) {
        const firstField = error.errors
            ? Object.values(error.errors)[0]?.[0]
            : undefined;
        if (error.status === 422 && firstField) {
            return firstField;
        }
        return error.message || fallback;
    }

    return error instanceof Error && error.message ? error.message : fallback;
}

/**
 * Errors the HTTP layer already announces with a toast (network, 401, 403,
 * 419, 429, 5xx) — callers only toast the rest to avoid duplicates.
 */
export function isAnnouncedGlobally(error: ApiError): boolean {
    return (
        error.status === 0 ||
        error.status === 401 ||
        error.status === 403 ||
        error.status === 419 ||
        error.status === 429 ||
        error.status >= 500
    );
}
