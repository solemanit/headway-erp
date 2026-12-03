import type { AxiosRequestConfig } from 'axios';
import type {
    AdminUser,
    AuditLog,
    CreateUserPayload,
    LoginActivity,
    PermissionMatrix,
    Role,
    UpdateUserPayload,
    UserOption,
} from '@/types/admin';
import { del, get, getPaginated, post, put } from './http';
import type {
    ApiResponse,
    ListParams,
    MessageResponse,
    Paginated,
    RequestOptions,
} from './types';

/**
 * Administration API (routes/api/v1/access.php + system.php).
 *
 * Mutations are sent with `silent: true`: the admin screens show the API's
 * own message (e.g. "Only a Super Admin can manage a Super Admin account.")
 * inline or as a toast instead of the generic global 403 text. 401 and
 * deactivated-account responses are still handled globally.
 */
const MUTATION: AxiosRequestConfig = { silent: true };

function withSignal(options?: RequestOptions): AxiosRequestConfig {
    return options?.signal ? { signal: options.signal } : {};
}

/* ------------------------------------------------------------------ *
 * Users (users.*)
 * ------------------------------------------------------------------ */

/** GET /users?search=&filter[status]=&filter[role]=&sort=name|email|created_at|last_login_at */
export function listUsers(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<AdminUser>> {
    return getPaginated<AdminUser>('/users', params, withSignal(options));
}

export function getUser(id: number): Promise<ApiResponse<AdminUser>> {
    return get<AdminUser>(`/users/${id}`);
}

export function createUser(
    payload: CreateUserPayload,
): Promise<ApiResponse<AdminUser>> {
    return post<AdminUser>('/users', payload, MUTATION);
}

export function updateUser(
    id: number,
    payload: UpdateUserPayload,
): Promise<ApiResponse<AdminUser>> {
    return put<AdminUser>(`/users/${id}`, payload, MUTATION);
}

/** Soft delete; the account is signed out everywhere. */
export function deleteUser(id: number): Promise<MessageResponse> {
    return del(`/users/${id}`, MUTATION);
}

export function activateUser(id: number): Promise<ApiResponse<AdminUser>> {
    return post<AdminUser>(`/users/${id}/activate`, undefined, MUTATION);
}

/** Also revokes the user's sessions and API tokens. */
export function deactivateUser(id: number): Promise<ApiResponse<AdminUser>> {
    return post<AdminUser>(`/users/${id}/deactivate`, undefined, MUTATION);
}

/** Replace the user's roles (an empty list removes all). */
export function updateUserRoles(
    id: number,
    roles: string[],
): Promise<ApiResponse<AdminUser>> {
    return put<AdminUser>(`/users/${id}/roles`, { roles }, MUTATION);
}

/** Set a new password chosen by an administrator (signs the user out everywhere). */
export function resetUserPassword(
    id: number,
    password: string,
): Promise<MessageResponse> {
    return post(`/users/${id}/reset-password`, { password }, MUTATION);
}

/** GET /users/options?search= — active users (max 50) for select boxes. */
export function fetchUserOptions(
    search = '',
): Promise<ApiResponse<UserOption[]>> {
    return get<UserOption[]>(
        '/users/options',
        search.trim() !== '' ? { search: search.trim() } : undefined,
        { silent: true },
    );
}

/* ------------------------------------------------------------------ *
 * Roles & permissions (roles.*)
 * ------------------------------------------------------------------ */

/** GET /roles?search=&sort=name|users_count|permissions_count|created_at */
export function listRoles(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<Role>> {
    return getPaginated<Role>('/roles', params, withSignal(options));
}

/** Every role (one page of up to 100) — for filters and role pickers. */
export async function fetchAllRoles(
    config: AxiosRequestConfig = {},
): Promise<Role[]> {
    const response = await getPaginated<Role>(
        '/roles',
        { per_page: 100, sort: 'name' },
        config,
    );

    return response.data;
}

/** GET /roles/{id} — includes the permission names. */
export function getRole(id: number): Promise<ApiResponse<Role>> {
    return get<Role>(`/roles/${id}`, undefined, { silent: true });
}

export function createRole(name: string): Promise<ApiResponse<Role>> {
    return post<Role>('/roles', { name }, MUTATION);
}

export function renameRole(
    id: number,
    name: string,
): Promise<ApiResponse<Role>> {
    return put<Role>(`/roles/${id}`, { name }, MUTATION);
}

/** 409 `role_in_use` while users still hold the role. */
export function deleteRole(id: number): Promise<MessageResponse> {
    return del(`/roles/${id}`, MUTATION);
}

/** Replace the role's permission set. */
export function updateRolePermissions(
    id: number,
    permissions: string[],
): Promise<ApiResponse<Role>> {
    return put<Role>(`/roles/${id}/permissions`, { permissions }, MUTATION);
}

/** GET /permissions — grouped module × action matrix. */
export function fetchPermissionMatrix(): Promise<
    ApiResponse<PermissionMatrix>
> {
    return get<PermissionMatrix>('/permissions');
}

/* ------------------------------------------------------------------ *
 * Audit logs & login activity (audit_logs.*)
 * ------------------------------------------------------------------ */

/**
 * GET /audit-logs — filter[user_id|event|auditable_type|auditable_id|date_from|date_to],
 * ?search=, sort=created_at|event|id (default -created_at).
 */
export function listAuditLogs(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<AuditLog>> {
    return getPaginated<AuditLog>('/audit-logs', params, withSignal(options));
}

export function getAuditLog(id: number): Promise<ApiResponse<AuditLog>> {
    return get<AuditLog>(`/audit-logs/${id}`, undefined, { silent: true });
}

/** Export path for ExportMenu (audit_logs.export). */
export const AUDIT_LOG_EXPORT_URL = '/audit-logs/export';

/**
 * GET /login-activities — ?search= (email or IP),
 * filter[user_id|status|email|date_from|date_to], sort=created_at|email|status.
 */
export function listLoginActivities(
    params: ListParams,
    options?: RequestOptions,
): Promise<Paginated<LoginActivity>> {
    return getPaginated<LoginActivity>(
        '/login-activities',
        params,
        withSignal(options),
    );
}
