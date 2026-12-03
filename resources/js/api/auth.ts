import type {
    ApiToken,
    AuthSession,
    AuthUser,
    ChangePasswordPayload,
    LoginCredentials,
    LoginResult,
    ResetPasswordPayload,
    UpdateProfilePayload,
    UserSession,
} from '@/types/auth';
import { del, get, post, postForm, put } from './http';
import type { ApiResponse, MessageResponse } from './types';

const SUPER_ADMIN_ROLE = 'Super Admin';

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/** Accepts ["Admin"] or [{ name: "Admin" }]. */
function namesOf(value: unknown): string[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value
        .map((item) => {
            if (typeof item === 'string') {
                return item;
            }
            if (isRecord(item) && typeof item.name === 'string') {
                return item.name;
            }
            return null;
        })
        .filter((name): name is string => name !== null);
}

/**
 * Normalise the GET /auth/me payload. Supports both
 * `{ user: {...}, roles, permissions, is_super_admin }` and a flat user object
 * carrying `roles`, `permissions` and `is_super_admin`.
 */
export function normalizeAuthSession(payload: unknown): AuthSession | null {
    if (!isRecord(payload)) {
        return null;
    }
    const userSource = isRecord(payload.user) ? payload.user : payload;
    if (
        typeof userSource.id !== 'number' &&
        typeof userSource.id !== 'string'
    ) {
        return null;
    }

    const roles = namesOf(payload.roles ?? userSource.roles);
    const permissions = namesOf(payload.permissions ?? userSource.permissions);
    const flag = payload.is_super_admin ?? userSource.is_super_admin;
    const isSuperAdmin =
        typeof flag === 'boolean' ? flag : roles.includes(SUPER_ADMIN_ROLE);

    const user = { ...userSource } as Record<string, unknown>;
    delete user.roles;
    delete user.permissions;
    delete user.is_super_admin;

    return {
        user: {
            ...user,
            id: Number(userSource.id),
            name: typeof userSource.name === 'string' ? userSource.name : '',
            email: typeof userSource.email === 'string' ? userSource.email : '',
            phone:
                typeof userSource.phone === 'string' ? userSource.phone : null,
            avatar_url:
                typeof userSource.avatar_url === 'string'
                    ? userSource.avatar_url
                    : null,
            status:
                typeof userSource.status === 'string'
                    ? userSource.status
                    : 'active',
        } as AuthUser,
        roles,
        permissions,
        isSuperAdmin,
    };
}

/** Extract the user from profile/avatar responses (`{ user }` or the user itself). */
export function extractUser(payload: unknown): AuthUser | null {
    return normalizeAuthSession(payload)?.user ?? null;
}

export async function login(
    credentials: LoginCredentials,
): Promise<LoginResult> {
    const response = await post<unknown>('/auth/login', credentials, {
        silent: true,
        skipAuthRedirect: true,
    });
    const data = isRecord(response.data) ? response.data : {};
    const session = normalizeAuthSession(
        isRecord(data.user) ? data.user : data,
    );

    return {
        user: session?.user ?? null,
        session,
        token: typeof data.token === 'string' ? data.token : null,
    };
}

export function logout(): Promise<MessageResponse> {
    return post('/auth/logout', undefined, {
        silent: true,
        skipAuthRedirect: true,
    });
}

/** Current session; resolves null when signed out (401). */
export async function fetchMe(): Promise<AuthSession | null> {
    const response = await get<unknown>('/auth/me', undefined, {
        silent: true,
        skipAuthRedirect: true,
    });

    return normalizeAuthSession(response.data);
}

export function forgotPassword(email: string): Promise<MessageResponse> {
    return post(
        '/auth/forgot-password',
        { email },
        { silent: true, skipAuthRedirect: true },
    );
}

export function resetPassword(
    payload: ResetPasswordPayload,
): Promise<MessageResponse> {
    return post('/auth/reset-password', payload, {
        silent: true,
        skipAuthRedirect: true,
    });
}

export function changePassword(
    payload: ChangePasswordPayload,
): Promise<MessageResponse> {
    return put('/auth/password', payload);
}

export async function updateProfile(
    payload: UpdateProfilePayload,
): Promise<ApiResponse<AuthUser | null>> {
    const response = await put<unknown>('/auth/profile', payload);

    return { ...response, data: extractUser(response.data) };
}

export async function uploadAvatar(
    file: File,
    onProgress?: (percent: number) => void,
): Promise<ApiResponse<AuthUser | null>> {
    const response = await postForm<unknown>(
        '/auth/profile/avatar',
        { avatar: file },
        {
            onUploadProgress: (event) => {
                if (onProgress && event.total) {
                    onProgress(Math.round((event.loaded / event.total) * 100));
                }
            },
        },
    );

    return { ...response, data: extractUser(response.data) };
}

export function listSessions(): Promise<ApiResponse<UserSession[]>> {
    return get<UserSession[]>('/auth/sessions');
}

export function revokeSession(id: string): Promise<MessageResponse> {
    return del(`/auth/sessions/${encodeURIComponent(id)}`);
}

export function logoutOtherSessions(
    currentPassword: string,
): Promise<MessageResponse> {
    return post('/auth/sessions/logout-others', {
        current_password: currentPassword,
    });
}

export function listTokens(): Promise<ApiResponse<ApiToken[]>> {
    return get<ApiToken[]>('/auth/tokens');
}

export function revokeToken(id: number): Promise<MessageResponse> {
    return del(`/auth/tokens/${id}`);
}
