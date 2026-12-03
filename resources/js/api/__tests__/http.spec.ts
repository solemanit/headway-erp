import {
    AxiosError,
    AxiosHeaders,
    type AxiosAdapter,
    type AxiosResponse,
    type InternalAxiosRequestConfig,
} from 'axios';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    configureHttp,
    get,
    http,
    normalizeError,
    post,
    serializeParams,
    toFormData,
} from '../http';
import { ApiError } from '../types';

type Reply = {
    status: number;
    data: unknown;
    headers?: Record<string, string>;
};

const originalAdapter = http.defaults.adapter;
let replies: Array<(config: InternalAxiosRequestConfig) => Reply>;
let requests: InternalAxiosRequestConfig[];

const adapter: AxiosAdapter = (config) => {
    requests.push(config);
    const next = replies.shift();
    if (!next) {
        return Promise.reject(new Error(`Unexpected request to ${config.url}`));
    }
    const reply = next(config);
    const response: AxiosResponse = {
        data: reply.data,
        status: reply.status,
        statusText: String(reply.status),
        headers: new AxiosHeaders(reply.headers ?? {}),
        config,
        request: {},
    };
    if (reply.status >= 200 && reply.status < 300) {
        return Promise.resolve(response);
    }
    return Promise.reject(
        new AxiosError(
            `Request failed with status code ${reply.status}`,
            'ERR_BAD_RESPONSE',
            config,
            {},
            response,
        ),
    );
};

const hooks = {
    onUnauthenticated: vi.fn(),
    onAccountInactive: vi.fn(),
    notify: vi.fn(),
};

describe('http client', () => {
    beforeEach(() => {
        replies = [];
        requests = [];
        http.defaults.adapter = adapter;
        hooks.onUnauthenticated.mockReset();
        hooks.onAccountInactive.mockReset();
        hooks.notify.mockReset();
        configureHttp(hooks);
    });

    afterEach(() => {
        http.defaults.adapter = originalAdapter;
    });

    it('returns the success envelope', async () => {
        replies.push(() => ({
            status: 200,
            data: { success: true, message: null, data: { id: 1 } },
        }));

        const response = await get<{ id: number }>('/courses/1');

        expect(response.data.id).toBe(1);
        expect(requests[0]?.baseURL).toBe('/api/v1');
        expect(requests[0]?.withCredentials).toBe(true);
    });

    it('normalises 422 validation errors', async () => {
        replies.push(() => ({
            status: 422,
            data: {
                success: false,
                message: 'The given data was invalid.',
                errors: { name: ['The name field is required.'] },
            },
        }));

        const error = await post('/courses', {}).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(ApiError);
        const apiError = error as ApiError;
        expect(apiError.status).toBe(422);
        expect(apiError.message).toBe('The given data was invalid.');
        expect(apiError.errors).toEqual({
            name: ['The name field is required.'],
        });
        expect(apiError.isValidation).toBe(true);
        expect(apiError.fieldError('name')).toBe('The name field is required.');
        expect(hooks.notify).not.toHaveBeenCalled();
    });

    it('keeps business error codes and Retry-After', async () => {
        replies.push(() => ({
            status: 429,
            data: {
                success: false,
                message:
                    'Too many requests. Please slow down and try again shortly.',
            },
            headers: { 'retry-after': '42' },
        }));

        const error = (await get('/payments').catch(
            (caught: unknown) => caught,
        )) as ApiError;

        expect(error.status).toBe(429);
        expect(error.retryAfter).toBe(42);
        expect(hooks.notify).toHaveBeenCalledWith(
            'warning',
            'Too many requests. Please slow down and try again shortly.',
        );
    });

    it('calls the unauthenticated hook on 401 unless skipped', async () => {
        replies.push(() => ({
            status: 401,
            data: { success: false, message: 'Unauthenticated.' },
        }));
        replies.push(() => ({
            status: 401,
            data: { success: false, message: 'Unauthenticated.' },
        }));

        await get('/courses').catch(() => undefined);
        await get('/auth/me', undefined, { skipAuthRedirect: true }).catch(
            () => undefined,
        );

        expect(hooks.onUnauthenticated).toHaveBeenCalledTimes(1);
    });

    it('signals deactivated accounts', async () => {
        replies.push(() => ({
            status: 403,
            data: {
                success: false,
                message: 'Your account has been deactivated.',
                code: 'account_inactive',
            },
        }));

        const error = (await get('/courses').catch(
            (caught: unknown) => caught,
        )) as ApiError;

        expect(error.code).toBe('account_inactive');
        expect(hooks.onAccountInactive).toHaveBeenCalledTimes(1);
        expect(hooks.notify).not.toHaveBeenCalled();
    });

    it('toasts a permission message on 403 and a generic one on 500', async () => {
        replies.push(() => ({
            status: 403,
            data: { success: false, message: 'This action is unauthorized.' },
        }));
        replies.push(() => ({
            status: 500,
            data: {
                success: false,
                message: 'Server error. Please try again later.',
            },
        }));

        await get('/roles').catch(() => undefined);
        await get('/reports').catch(() => undefined);

        expect(hooks.notify).toHaveBeenNthCalledWith(
            1,
            'error',
            'You do not have permission to perform this action.',
        );
        expect(hooks.notify).toHaveBeenNthCalledWith(
            2,
            'error',
            'Server error. Please try again later.',
        );
    });

    it('does not toast silent requests', async () => {
        replies.push(() => ({
            status: 500,
            data: { success: false, message: 'Server error.' },
        }));

        await get('/notifications/unread-count', undefined, {
            silent: true,
        }).catch(() => undefined);

        expect(hooks.notify).not.toHaveBeenCalled();
    });

    it('refreshes the CSRF cookie and retries once after a 419', async () => {
        replies.push(() => ({
            status: 419,
            data: { success: false, message: 'CSRF token mismatch.' },
        }));
        replies.push(() => ({ status: 204, data: '' }));
        replies.push(() => ({
            status: 200,
            data: { success: true, message: 'Saved.', data: null },
        }));

        const response = await post('/courses', { name: 'Networking' });

        expect(response.message).toBe('Saved.');
        expect(requests.map((request) => request.url)).toEqual([
            '/courses',
            '/sanctum/csrf-cookie',
            '/courses',
        ]);
        expect(requests[1]?.baseURL).toBe('');
    });

    it('gives up after one CSRF retry', async () => {
        replies.push(() => ({
            status: 419,
            data: { success: false, message: 'CSRF token mismatch.' },
        }));
        replies.push(() => ({ status: 204, data: '' }));
        replies.push(() => ({
            status: 419,
            data: { success: false, message: 'CSRF token mismatch.' },
        }));

        const error = (await post('/courses', {}).catch(
            (caught: unknown) => caught,
        )) as ApiError;

        expect(error.status).toBe(419);
        expect(requests).toHaveLength(3);
    });

    it('parses JSON errors from blob responses', async () => {
        replies.push(() => ({
            status: 403,
            data: new Blob(
                [
                    JSON.stringify({
                        success: false,
                        message: 'Export not allowed.',
                    }),
                ],
                { type: 'application/json' },
            ),
        }));

        const error = (await http
            .get('/courses/export', { responseType: 'blob', silent: true })
            .catch((caught: unknown) => caught)) as ApiError;

        expect(error.status).toBe(403);
        expect(error.message).toBe('Export not allowed.');
    });

    it('normalises network failures', async () => {
        const networkError = new AxiosError(
            'Network Error',
            'ERR_NETWORK',
            {} as InternalAxiosRequestConfig,
        );
        const error = await normalizeError(networkError);

        expect(error.status).toBe(0);
        expect(error.isNetworkError).toBe(true);
        expect(error.message).toContain('Network error');
    });
});

describe('serializeParams', () => {
    it('serialises filters, sorting and arrays like spatie query-builder expects', () => {
        const query = serializeParams({
            page: 2,
            per_page: 25,
            search: 'web',
            sort: '-created_at',
            filter: {
                status: 'active',
                course_id: 3,
                ids: [1, 2],
                unread: true,
                empty: '',
                none: null,
            },
            include: ['course', 'batch'],
            tags: ['a', 'b'],
            skipped: undefined,
        });

        expect(query).toBe(
            'page=2&per_page=25&search=web&sort=-created_at&filter[status]=active&filter[course_id]=3&filter[ids]=1%2C2&filter[unread]=1&include=course%2Cbatch&tags[]=a&tags[]=b',
        );
    });

    it('returns an empty string for no params', () => {
        expect(serializeParams(undefined)).toBe('');
        expect(serializeParams({})).toBe('');
    });
});

describe('toFormData', () => {
    it('uses Laravel bracket notation and converts booleans', () => {
        const file = new File(['x'], 'receipt.pdf', {
            type: 'application/pdf',
        });
        const form = toFormData({
            title: 'Rent',
            paid: true,
            document: file,
            tags: ['a', 'b'],
            meta: { vendor: 'ACME' },
            note: null,
        });

        expect(form.get('title')).toBe('Rent');
        expect(form.get('paid')).toBe('1');
        expect((form.get('document') as File).name).toBe('receipt.pdf');
        expect(form.getAll('tags[]')).toEqual(['a', 'b']);
        expect(form.get('meta[vendor]')).toBe('ACME');
        expect(form.get('note')).toBe('');
    });
});
