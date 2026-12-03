/** GET /settings/public (no auth): branding + localisation (§10). */
export interface PublicSettings {
    institute_name: string;
    institute_tagline: string | null;
    logo_url: string | null;
    currency_code: string;
    currency_symbol: string;
    [key: string]: unknown;
}

export type SettingValue =
    | string
    | number
    | boolean
    | null
    | Record<string, unknown>
    | unknown[];

export type SettingType =
    | 'string'
    | 'integer'
    | 'decimal'
    | 'boolean'
    | 'json'
    | 'file';

/** One setting with metadata, as listed by GET /settings. File settings carry their public URL as value. */
export interface SettingItem {
    key: string;
    label: string;
    type: SettingType;
    value: SettingValue;
    is_public: boolean;
    options?: Array<{ value: string | number; label: string }>;
}

/** GET /settings (settings.view): `{ general: { label, settings: [...] }, finance: {...}, ... }`. */
export type SettingsGroups = Record<
    string,
    { label: string; settings: SettingItem[] }
>;

/** PUT /settings body (settings.manage): flat `{ key: value }` map of the settings to change. */
export type SettingsUpdatePayload = Record<string, SettingValue>;

/**
 * GET /accounts/options?postable=1&cash_like=1 (Accounting module): postable,
 * active cash / bank / mobile-wallet accounts for the payment-method mapping.
 * The `payment_method_accounts` setting stores the account **code**.
 */
export interface PaymentAccountOption {
    id: number;
    label: string;
    code: string;
    type?: string | null;
    sub_type?: string | null;
    [key: string]: unknown;
}
