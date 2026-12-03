import type {
    PaymentAccountOption,
    PublicSettings,
    SettingsGroups,
    SettingsUpdatePayload,
} from '@/types/settings';
import { get, postForm, put } from './http';
import type { ApiResponse } from './types';

/** Branding & currency for the login screen and the app shell (no auth). */
export function fetchPublicSettings(): Promise<ApiResponse<PublicSettings>> {
    return get<PublicSettings>('/settings/public', undefined, {
        silent: true,
        skipAuthRedirect: true,
    });
}

/** All settings grouped by group (requires settings.view). */
export function fetchSettings(): Promise<ApiResponse<SettingsGroups>> {
    return get<SettingsGroups>('/settings');
}

/** Update settings (requires settings.manage). Body is a flat `{ key: value }` map. */
export function updateSettings(
    values: SettingsUpdatePayload,
): Promise<ApiResponse<SettingsGroups>> {
    return put<SettingsGroups>('/settings', values);
}

/** Upload a new institute logo (requires settings.manage). */
export function uploadLogo(
    file: File,
    onProgress?: (percent: number) => void,
): Promise<ApiResponse<{ logo_url: string | null }>> {
    return postForm<{ logo_url: string | null }>(
        '/settings/logo',
        { logo: file },
        {
            onUploadProgress: (event) => {
                if (onProgress && event.total) {
                    onProgress(Math.round((event.loaded / event.total) * 100));
                }
            },
        },
    );
}

/** Remove the institute logo (settings.manage): file settings can only be cleared through PUT. */
export function removeLogo(): Promise<ApiResponse<SettingsGroups>> {
    return put<SettingsGroups>('/settings', { logo_path: null });
}

/**
 * Accounts that can receive payments, for the payment-method mapping
 * (Accounting module endpoint). Silent: callers fall back to a code input
 * when the endpoint is unavailable or not permitted.
 */
export function fetchPaymentAccountOptions(): Promise<
    ApiResponse<PaymentAccountOption[]>
> {
    return get<PaymentAccountOption[]>(
        '/accounts/options',
        { postable: 1, cash_like: 1 },
        { silent: true },
    );
}
