import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { ApiError } from '@/api/types';
import { useForm } from '../useForm';

const toast = vi.hoisted(() => ({
    success: vi.fn(),
    error: vi.fn(),
    warning: vi.fn(),
    info: vi.fn(),
}));

vi.mock('../useToast', () => ({
    toastApi: toast,
    useToast: () => toast,
}));

function validationError(errors: Record<string, string[]>): ApiError {
    return new ApiError({
        status: 422,
        message: 'The given data was invalid.',
        errors,
    });
}

describe('useForm', () => {
    beforeEach(() => {
        toast.success.mockReset();
        toast.error.mockReset();
    });

    it('maps 422 validation errors to fields and calls onError', async () => {
        const form = useForm({ name: '', email: '' });
        const onError = vi.fn();
        const onSuccess = vi.fn();

        const result = await form.submit(
            () =>
                Promise.reject(
                    validationError({
                        name: ['The name field is required.'],
                        'items.0.course_id': ['Invalid course.'],
                    }),
                ),
            { onError, onSuccess },
        );

        expect(result).toBeUndefined();
        expect(form.errors.name).toEqual(['The name field is required.']);
        expect(form.error('name')).toBe('The name field is required.');
        expect(form.error('items.0.course_id')).toBe('Invalid course.');
        expect(form.hasErrors).toBe(true);
        expect(form.processing).toBe(false);
        expect(onError).toHaveBeenCalledTimes(1);
        expect(onSuccess).not.toHaveBeenCalled();
        // Field errors are shown inline, not as a toast.
        expect(toast.error).not.toHaveBeenCalled();
    });

    it('toasts business-rule errors that have no field errors', async () => {
        const form = useForm({ amount: '100.00' });

        await form.submit(() =>
            Promise.reject(
                new ApiError({
                    status: 422,
                    message: 'Accounting period Dec 2026 is closed.',
                }),
            ),
        );

        expect(toast.error).toHaveBeenCalledWith(
            'Accounting period Dec 2026 is closed.',
        );
        expect(form.hasErrors).toBe(false);
    });

    it('does not double-toast errors the HTTP layer already announced', async () => {
        const form = useForm({ amount: '100.00' });

        await form.submit(() =>
            Promise.reject(
                new ApiError({ status: 500, message: 'Server error.' }),
            ),
        );
        await form.submit(() =>
            Promise.reject(
                new ApiError({ status: 403, message: 'Forbidden.' }),
            ),
        );

        expect(toast.error).not.toHaveBeenCalled();
    });

    it('prevents double submission while processing', async () => {
        const form = useForm({ name: 'Web Development' });
        let resolve: (value: { message: string }) => void = () => undefined;
        const handler = vi.fn(
            () =>
                new Promise<{ message: string }>((done) => {
                    resolve = done;
                }),
        );

        const first = form.submit(handler);
        const second = form.submit(handler);

        expect(form.processing).toBe(true);
        expect(await second).toBeUndefined();
        expect(handler).toHaveBeenCalledTimes(1);

        resolve({ message: 'Course created successfully.' });
        await first;
        expect(form.processing).toBe(false);
    });

    it('calls onSuccess and toasts the envelope message', async () => {
        const form = useForm({ name: 'Graphic Design' });
        const onSuccess = vi.fn();
        const onFinish = vi.fn();
        const response = {
            success: true,
            message: 'Category created successfully.',
            data: { id: 7 },
        };

        const result = await form.submit(
            (data) =>
                Promise.resolve({
                    ...response,
                    data: { ...response.data, name: data.name },
                }),
            {
                onSuccess,
                onFinish,
            },
        );

        expect(result?.data.id).toBe(7);
        expect(onSuccess).toHaveBeenCalledWith(
            expect.objectContaining({
                message: 'Category created successfully.',
            }),
        );
        expect(onFinish).toHaveBeenCalledTimes(1);
        expect(toast.success).toHaveBeenCalledWith(
            'Category created successfully.',
        );
        expect(form.recentlySuccessful).toBe(true);
    });

    it('supports custom and disabled success messages', async () => {
        const form = useForm({ name: 'x' });

        await form.submit(() => Promise.resolve({ message: 'From API' }), {
            successMessage: 'Saved!',
        });
        await form.submit(() => Promise.resolve({ message: 'From API' }), {
            successMessage: false,
        });

        expect(toast.success).toHaveBeenCalledTimes(1);
        expect(toast.success).toHaveBeenCalledWith('Saved!');
    });

    it('clears a field error when its value changes and resets to defaults', async () => {
        const form = useForm({ name: '', phone: '' });
        form.setErrors({ name: ['Required.'], phone: ['Invalid.'] });

        form.data.name = 'Rahim';
        await Promise.resolve();

        expect(form.error('name')).toBeUndefined();
        expect(form.error('phone')).toBe('Invalid.');
        expect(form.isDirty).toBe(true);

        form.reset();
        expect(form.data.name).toBe('');
        expect(form.isDirty).toBe(false);
        expect(form.hasErrors).toBe(false);
    });

    it('rethrows errors that are not API errors', async () => {
        const form = useForm({ name: '' });

        await expect(
            form.submit(() => Promise.reject(new TypeError('boom'))),
        ).rejects.toThrow('boom');
        expect(form.processing).toBe(false);
    });
});
