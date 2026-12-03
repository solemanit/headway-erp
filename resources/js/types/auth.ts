/** Authenticated user as returned by the Auth API (§11 Auth). */
export interface AuthUser {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar_url: string | null;
    status: string;
    status_label?: string;
    email_verified_at?: string | null;
    last_login_at?: string | null;
    last_login_ip?: string | null;
    created_at?: string | null;
    updated_at?: string | null;
    [key: string]: unknown;
}

/** Normalised result of GET /auth/me. */
export interface AuthSession {
    user: AuthUser;
    roles: string[];
    permissions: string[];
    isSuperAdmin: boolean;
}

export interface LoginCredentials {
    email: string;
    password: string;
    remember?: boolean;
}

export interface LoginResult {
    user: AuthUser | null;
    /** Roles/permissions when the login response includes them. */
    session: AuthSession | null;
    token?: string | null;
}

export interface ResetPasswordPayload {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export interface ChangePasswordPayload {
    current_password: string;
    password: string;
    password_confirmation: string;
}

export interface UpdateProfilePayload {
    name: string;
    email: string;
    phone: string | null;
    /** Required by the API when the e-mail address changes. */
    current_password?: string;
}

/** Browser session (database session driver). */
export interface UserSession {
    id: string;
    ip_address: string | null;
    user_agent: string | null;
    browser?: string | null;
    platform?: string | null;
    device?: string | null;
    is_current: boolean;
    /** ISO-8601 time of the last request made with this session. */
    last_activity: string | null;
}

/** Sanctum personal access token (external clients). */
export interface ApiToken {
    id: number;
    name: string;
    abilities?: string[];
    last_used_at: string | null;
    created_at: string | null;
    expires_at?: string | null;
    /** True when this request was authenticated with the token. */
    is_current?: boolean;
}
