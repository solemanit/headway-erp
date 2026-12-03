/**
 * Shared API contract types (ARCHITECTURE §4).
 */

/** Success envelope: { success, message, data, meta? }. */
export interface ApiResponse<T> {
    success: boolean;
    message: string | null;
    data: T;
    meta?: Record<string, unknown>;
}

/** Envelope for endpoints that only return a message (delete, actions). */
export type MessageResponse = ApiResponse<null>;

export interface PaginationMeta {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
    from: number | null;
    to: number | null;
}

/**
 * Paginated envelope. `TExtra` describes extra meta keys some endpoints add
 * (e.g. `{ summary: {...} }`).
 */
export interface Paginated<T, TExtra extends object = Record<string, unknown>> {
    success: boolean;
    message: string | null;
    data: T[];
    meta: PaginationMeta & TExtra;
}

/** Laravel validation errors: { field: [messages] }. */
export type ValidationErrors = Record<string, string[]>;

export interface ApiErrorInit {
    status: number;
    message: string;
    errors?: ValidationErrors;
    code?: string;
    retryAfter?: number;
    data?: unknown;
}

/**
 * Every failed request is normalised to an ApiError.
 * `status` is 0 for network failures / timeouts.
 */
export class ApiError extends Error {
    readonly status: number;
    readonly errors?: ValidationErrors;
    readonly code?: string;
    /** Seconds from the Retry-After header (429 responses). */
    readonly retryAfter?: number;
    /** Raw response body. */
    readonly data?: unknown;

    constructor(init: ApiErrorInit) {
        super(init.message);
        this.name = 'ApiError';
        this.status = init.status;
        this.errors = init.errors;
        this.code = init.code;
        this.retryAfter = init.retryAfter;
        this.data = init.data;
    }

    get isValidation(): boolean {
        return (
            this.status === 422 &&
            !!this.errors &&
            Object.keys(this.errors).length > 0
        );
    }

    get isUnauthenticated(): boolean {
        return this.status === 401;
    }

    get isForbidden(): boolean {
        return this.status === 403;
    }

    get isNotFound(): boolean {
        return this.status === 404;
    }

    get isNetworkError(): boolean {
        return this.status === 0;
    }

    /** First validation message for a field (dot notation for nested keys). */
    fieldError(field: string): string | undefined {
        return this.errors?.[field]?.[0];
    }
}

export function isApiError(value: unknown): value is ApiError {
    return value instanceof ApiError;
}

/** Item returned by `/{resource}/options` endpoints (§4). */
export interface Option {
    id: number | string;
    label: string;
    [key: string]: unknown;
}

/** Item consumed by select-like UI components. */
export interface SelectOption<V extends string | number = string | number> {
    value: V;
    label: string;
    description?: string;
    disabled?: boolean;
}

export type FilterValue =
    | string
    | number
    | boolean
    | null
    | undefined
    | Array<string | number>;

/** Query parameters for list endpoints (spatie/laravel-query-builder). */
export interface ListParams {
    page?: number;
    per_page?: number;
    search?: string;
    /** "name" ascending, "-name" descending; comma separated for several. */
    sort?: string;
    filter?: Record<string, FilterValue>;
    include?: string | string[];
    [key: string]: unknown;
}

export interface RequestOptions {
    signal?: AbortSignal;
}
