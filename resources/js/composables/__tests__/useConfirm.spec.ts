import { describe, expect, it } from 'vite-plus/test';
import { ApiError } from '@/api/types';
import {
    acceptConfirm,
    cancelConfirm,
    confirmState,
    setConfirmValue,
    useConfirm,
} from '../useConfirm';

describe('useConfirm', () => {
    it('resolves true when accepted', async () => {
        const { confirm } = useConfirm();
        const pending = confirm({ title: 'Delete course?', variant: 'danger' });

        expect(confirmState.open).toBe(true);
        expect(confirmState.request?.options.title).toBe('Delete course?');

        await acceptConfirm();

        await expect(pending).resolves.toBe(true);
        expect(confirmState.open).toBe(false);
    });

    it('resolves false when cancelled', async () => {
        const { confirm } = useConfirm();
        const pending = confirm({ title: 'Void payment?' });

        cancelConfirm();

        await expect(pending).resolves.toBe(false);
        expect(confirmState.open).toBe(false);
    });

    it('keeps the dialog open with the error when onConfirm fails, then succeeds on retry', async () => {
        const { confirm } = useConfirm();
        let attempts = 0;
        const pending = confirm({
            title: 'Cancel invoice?',
            onConfirm: () => {
                attempts += 1;
                return attempts === 1
                    ? Promise.reject(
                          new ApiError({
                              status: 409,
                              message: 'Invoice already has payments.',
                          }),
                      )
                    : Promise.resolve();
            },
        });

        await acceptConfirm();
        expect(confirmState.open).toBe(true);
        expect(confirmState.error).toBe('Invoice already has payments.');

        await acceptConfirm();
        await expect(pending).resolves.toBe(true);
        expect(attempts).toBe(2);
    });

    it('validates and resolves prompt values', async () => {
        const { prompt } = useConfirm();
        const pending = prompt({
            title: 'Reject expense',
            inputLabel: 'Reason',
            required: true,
            minLength: 5,
        });

        await acceptConfirm();
        expect(confirmState.error).toBe('Reason is required.');

        setConfirmValue('bad');
        await acceptConfirm();
        expect(confirmState.error).toBe(
            'Reason must be at least 5 characters.',
        );

        setConfirmValue('  Missing receipt  ');
        await acceptConfirm();
        await expect(pending).resolves.toBe('Missing receipt');
    });

    it('resolves null when a prompt is cancelled', async () => {
        const { prompt } = useConfirm();
        const pending = prompt({
            title: 'Sign out other devices',
            inputLabel: 'Password',
            inputType: 'password',
        });

        cancelConfirm();

        await expect(pending).resolves.toBeNull();
    });

    it('supersedes an unanswered dialog', async () => {
        const { confirm } = useConfirm();
        const first = confirm({ title: 'First' });
        const second = confirm({ title: 'Second' });

        await expect(first).resolves.toBe(false);
        expect(confirmState.request?.options.title).toBe('Second');

        await acceptConfirm();
        await expect(second).resolves.toBe(true);
    });
});
