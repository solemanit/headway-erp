import axios, {
    type AxiosError,
    type AxiosRequestConfig,
    type AxiosResponse,
    type InternalAxiosRequestConfig,
} from 'axios';
import { toDateString } from '@/utils/format';
import {
    ApiError,
    type ApiResponse,
    type ListParams,
    type Paginated,
    type ValidationErrors,
} from './types';

/* ------------------------------------------------------------------ *
 * Query string serialisation
 * ------------------------------------------------------------------ */

const COMMA_LIST_KEYS = new Set(['include', 'sort', 'fields']);

function encodeKey(key: string): string {
    return key
        .split(/(\[|\])/)
        .map((part) =>
            part === '[' || part === ']' ? part : encodeURIComponent(part),
        )
        .join('');
}

/** String form of a scalar; objects fall back to JSON (never "[object Object]"). */
function scalarToString(value: unknown): string {
    if (typeof value === 'string') {
        return value;
    }
    if (
        typeof value === 'number' ||
        typeof value === 'bigint' ||
        typeof value === 'boolean'
    ) {
        return value.toString();
    }

    return JSON.stringify(value) ?? '';
}

function serializeValue(value: unknown): string | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }
    if (value instanceof Date) {
        return toDateString(value);
    }

    return scalarToString(value);
}

function appendParam(
    parts: string[],
    key: string,
    value: unknown,
    nested: boolean,
): void {
    if (Array.isArray(value)) {
        const items = value
            .map((item) => serializeValue(item))
            .filter((item): item is string => item !== null);
        if (items.length === 0) {
            return;
        }
        if (nested || COMMA_LIST_KEYS.has(key)) {
            parts.push(
                `${encodeKey(key)}=${encodeURIComponent(items.join(','))}`,
            );
        } else {
            for (const item of items) {
                parts.push(
                    `${encodeKey(`${key}[]`)}=${encodeURIComponent(item)}`,
                );
            }
        }
        return;
    }
    if (
        value !== null &&
        typeof value === 'object' &&
        !(value instanceof Date)
    ) {
        for (const [childKey, childValue] of Object.entries(
            value as Record<string, unknown>,
        )) {
            appendParam(parts, `${key}[${childKey}]`, childValue, true);
        }
        return;
    }
    const serialized = serializeValue(value);
    if (serialized !== null) {
        parts.push(`${encodeKey(key)}=${encodeURIComponent(serialized)}`);
    }
}

/**
 * Serialise list params the way Laravel / spatie query-builder expect:
 * `filter[status]=active&filter[ids]=1,2&sort=-created_at&tags[]=a`.
 * Empty values (null, undefined, '', []) are dropped.
 */
export function serializeParams(
    params: Record<string, unknown> | undefined | null,
): string {
    if (!params) {
        return '';
    }
    const parts: string[] = [];
    for (const [key, value] of Object.entries(params)) {
        appendParam(parts, key, value, false);
    }

    return parts.join('&');
}

/* ------------------------------------------------------------------ *
 * Axios instance
 * ------------------------------------------------------------------ */

export const http = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    withXSRFToken: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
    timeout: 60_000,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    paramsSerializer: {
        serialize: (params) =>
            serializeParams(params as Record<string, unknown>),
    },
});

export type NotifyLevel = 'error' | 'warning';

export interface HttpHooks {
    /** Called on 401 (unless the request opted out with skipAuthRedirect). */
    onUnauthenticated?: (error: ApiError) => void;
    /** Called when the API reports the signed-in account was deactivated. */
    onAccountInactive?: (error: ApiError) => void;
    /** Displays a global error message (toast). */
    notify?: (level: NotifyLevel, message: string) => void;
}

let hooks: HttpHooks = {};

/** Wire the HTTP layer to the app (auth store, router, toasts). Called once in app.ts. */
export function configureHttp(next: HttpHooks): void {
    hooks = { ...hooks, ...next };
}

let csrfRequest: Promise<void> | null = null;

/**
 * Fetch the Sanctum CSRF cookie (XSRF-TOKEN). Concurrent calls share one
 * request. Must run before login and is re-run automatically after a 419.
 */
export function ensureCsrfCookie(): Promise<void> {
    if (!csrfRequest) {
        csrfRequest = http
            .request({
                url: '/sanctum/csrf-cookie',
                baseURL: '',
                method: 'GET',
                silent: true,
                skipAuthRedirect: true,
                _csrfRetried: true,
            })
            .then(() => undefined)
            .finally(() => {
                csrfRequest = null;
            });
    }

    return csrfRequest;
}

/* ------------------------------------------------------------------ *
 * Error normalisation
 * ------------------------------------------------------------------ */

const DEFAULT_MESSAGES: Record<number, string> = {
    0: 'Network error. Please check your connection and try again.',
    400: 'The request could not be processed.',
    401: 'Your session has expired. Please sign in again.',
    403: 'You do not have permission to perform this action.',
    404: 'The requested resource was not found.',
    405: 'This action is not allowed.',
    409: 'This record was changed by another action. Please refresh and try again.',
    413: 'The uploaded file is too large.',
    419: 'Your session has expired. Please refresh the page and try again.',
    422: 'The given data was invalid.',
    429: 'Too many requests. Please slow down and try again shortly.',
    500: 'Server error. Please try again later.',
    503: 'The service is temporarily unavailable. Please try again shortly.',
};

export function defaultErrorMessage(status: number): string {
    return (
        DEFAULT_MESSAGES[status] ??
        (status >= 500
            ? (DEFAULT_MESSAGES[500] as string)
            : 'The request could not be completed.')
    );
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

async function readBlobText(blob: Blob): Promise<string> {
    if (typeof blob.text === 'function') {
        return blob.text();
    }

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () =>
            resolve(typeof reader.result === 'string' ? reader.result : '');
        reader.onerror = () => reject(reader.error);
        reader.readAsText(blob);
    });
}

async function parseBody(data: unknown): Promise<unknown> {
    let body = data;
    if (typeof Blob !== 'undefined' && body instanceof Blob) {
        try {
            body = await readBlobText(body);
        } catch {
            return null;
        }
    }
    if (typeof body === 'string' && body.trim().startsWith('{')) {
        try {
            return JSON.parse(body) as unknown;
        } catch {
            return body;
        }
    }

    return body;
}

function normalizeValidationErrors(
    value: unknown,
): ValidationErrors | undefined {
    if (!isRecord(value)) {
        return undefined;
    }
    const errors: ValidationErrors = {};
    for (const [field, messages] of Object.entries(value)) {
        if (Array.isArray(messages)) {
            errors[field] = messages.map((message) => scalarToString(message));
        } else if (messages !== null && messages !== undefined) {
            errors[field] = [scalarToString(messages)];
        }
    }

    return Object.keys(errors).length > 0 ? errors : undefined;
}

/** Convert anything thrown by axios (or elsewhere) into an ApiError. */
export async function normalizeError(error: unknown): Promise<ApiError> {
    if (error instanceof ApiError) {
        return error;
    }
    if (axios.isAxiosError(error)) {
        const axiosError = error as AxiosError;
        const response = axiosError.response;
        if (!response) {
            const timedOut =
                axiosError.code === 'ECONNABORTED' ||
                axiosError.code === 'ETIMEDOUT';
            return new ApiError({
                status: 0,
                message: timedOut
                    ? 'The server took too long to respond. Please try again.'
                    : defaultErrorMessage(0),
            });
        }
        const status = response.status;
        const body = await parseBody(response.data);
        const serverMessage =
            isRecord(body) &&
            typeof body.message === 'string' &&
            body.message.trim() !== ''
                ? body.message
                : null;
        const retryHeader = Number.parseInt(
            String(response.headers?.['retry-after'] ?? ''),
            10,
        );

        return new ApiError({
            status,
            message: serverMessage ?? defaultErrorMessage(status),
            errors: isRecord(body)
                ? normalizeValidationErrors(body.errors)
                : undefined,
            code:
                isRecord(body) && typeof body.code === 'string'
                    ? body.code
                    : undefined,
            retryAfter: Number.isFinite(retryHeader) ? retryHeader : undefined,
            data: body,
        });
    }
    if (error instanceof Error) {
        return new ApiError({
            status: 0,
            message: error.message || defaultErrorMessage(0),
        });
    }

    return new ApiError({
        status: 0,
        message: 'An unexpected error occurred.',
    });
}

export function isCancelledRequest(error: unknown): boolean {
    return axios.isCancel(error);
}

function handleGlobally(
    error: ApiError,
    config: AxiosRequestConfig | undefined,
): void {
    const silent = config?.silent === true;

    if (error.status === 401) {
        if (!config?.skipAuthRedirect) {
            hooks.onUnauthenticated?.(error);
        }
        return;
    }
    if (error.status === 403 && error.code === 'account_inactive') {
        if (!config?.skipAuthRedirect) {
            hooks.onAccountInactive?.(error);
        }
        return;
    }
    if (silent) {
        return;
    }
    if (error.status === 403) {
        hooks.notify?.('error', defaultErrorMessage(403));
    } else if (error.status === 419) {
        hooks.notify?.('error', defaultErrorMessage(419));
    } else if (error.status === 429) {
        hooks.notify?.('warning', error.message);
    } else if (error.status === 0) {
        hooks.notify?.('error', error.message);
    } else if (error.status >= 500) {
        hooks.notify?.('error', defaultErrorMessage(error.status));
    }
}

http.interceptors.response.use(
    (response) => response,
    async (error: unknown) => {
        if (axios.isCancel(error)) {
            throw error;
        }
        const config = axios.isAxiosError(error)
            ? (error.config as InternalAxiosRequestConfig | undefined)
            : undefined;

        if (
            axios.isAxiosError(error) &&
            error.response?.status === 419 &&
            config &&
            !config._csrfRetried
        ) {
            config._csrfRetried = true;
            await ensureCsrfCookie();
            return http.request(config);
        }

        const apiError = await normalizeError(error);
        handleGlobally(apiError, config);
        throw apiError;
    },
);

/* ------------------------------------------------------------------ *
 * Typed helpers returning the envelope
 * ------------------------------------------------------------------ */

export async function get<T>(
    url: string,
    params?: ListParams | Record<string, unknown>,
    config: AxiosRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { data } = await http.get<ApiResponse<T>>(url, { ...config, params });
    return data;
}

export async function getPaginated<
    T,
    TExtra extends object = Record<string, unknown>,
>(
    url: string,
    params?: ListParams,
    config: AxiosRequestConfig = {},
): Promise<Paginated<T, TExtra>> {
    const { data } = await http.get<Paginated<T, TExtra>>(url, {
        ...config,
        params,
    });
    return data;
}

export async function post<T = null>(
    url: string,
    body?: unknown,
    config: AxiosRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { data } = await http.post<ApiResponse<T>>(url, body, config);
    return data;
}

export async function put<T = null>(
    url: string,
    body?: unknown,
    config: AxiosRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { data } = await http.put<ApiResponse<T>>(url, body, config);
    return data;
}

export async function patch<T = null>(
    url: string,
    body?: unknown,
    config: AxiosRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { data } = await http.patch<ApiResponse<T>>(url, body, config);
    return data;
}

export async function del<T = null>(
    url: string,
    config: AxiosRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { data } = await http.delete<ApiResponse<T>>(url, config);
    return data;
}

function appendFormValue(form: FormData, key: string, value: unknown): void {
    if (value === undefined) {
        return;
    }
    if (value === null) {
        form.append(key, '');
    } else if (value instanceof Blob) {
        form.append(key, value);
    } else if (typeof value === 'boolean') {
        form.append(key, value ? '1' : '0');
    } else if (value instanceof Date) {
        form.append(key, toDateString(value));
    } else if (Array.isArray(value)) {
        value.forEach((item, index) => {
            const isScalar =
                item instanceof Blob ||
                item === null ||
                typeof item !== 'object';
            appendFormValue(
                form,
                isScalar ? `${key}[]` : `${key}[${index}]`,
                item,
            );
        });
    } else if (typeof value === 'object') {
        for (const [childKey, childValue] of Object.entries(
            value as Record<string, unknown>,
        )) {
            appendFormValue(form, `${key}[${childKey}]`, childValue);
        }
    } else {
        form.append(key, scalarToString(value));
    }
}

/** Build multipart FormData from a plain object (Laravel bracket notation). */
export function toFormData(values: Record<string, unknown>): FormData {
    const form = new FormData();
    for (const [key, value] of Object.entries(values)) {
        appendFormValue(form, key, value);
    }

    return form;
}

export interface FormRequestConfig extends AxiosRequestConfig {
    /**
     * PHP cannot parse multipart PUT/PATCH bodies; the request is sent as POST
     * with `_method` so Laravel routes it to the PUT/PATCH route.
     */
    spoofMethod?: 'PUT' | 'PATCH';
}

/** POST multipart/form-data (file uploads). Supports onUploadProgress. */
export async function postForm<T = null>(
    url: string,
    body: FormData | Record<string, unknown>,
    config: FormRequestConfig = {},
): Promise<ApiResponse<T>> {
    const { spoofMethod, ...axiosConfig } = config;
    const form = body instanceof FormData ? body : toFormData(body);
    if (spoofMethod) {
        form.set('_method', spoofMethod);
    }
    // Axios lets the browser set the multipart boundary for FormData bodies.
    const { data } = await http.post<ApiResponse<T>>(url, form, axiosConfig);

    return data;
}

/** GET a binary response (exports, PDFs). */
export async function getBlob(
    url: string,
    params?: Record<string, unknown>,
    config: AxiosRequestConfig = {},
): Promise<AxiosResponse<Blob>> {
    return http.get<Blob>(url, { ...config, params, responseType: 'blob' });
}
