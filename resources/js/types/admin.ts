/**
 * Administration module types — match the Laravel API resources in
 * app/Http/Resources/V1/Admin (UserResource, RoleResource, AuditLogResource,
 * LoginActivityResource, UserOptionResource) and the permission matrix built
 * by App\Services\Admin\RoleService::permissionMatrix().
 */

/* ------------------------------------------------------------------ *
 * Users
 * ------------------------------------------------------------------ */

export type UserStatus = 'active' | 'inactive';

/** Per-row action hints computed by the API for the signed-in user. */
export interface UserCan {
    edit: boolean;
    delete: boolean;
    /** Activate / deactivate / reset password. */
    manage: boolean;
    assign_roles: boolean;
}

/** GET /users, /users/{id} (UserResource). */
export interface AdminUser {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    avatar_url: string | null;
    status: UserStatus;
    status_label: string;
    /** Role names, sorted (present when roles are loaded — always in lists). */
    roles?: string[];
    is_super_admin?: boolean;
    email_verified_at: string | null;
    last_login_at: string | null;
    last_login_ip: string | null;
    created_at: string | null;
    updated_at: string | null;
    deleted_at: string | null;
    can?: UserCan;
}

/** GET /users/options (UserOptionResource). */
export interface UserOption {
    id: number;
    label: string;
    name: string;
    email: string;
    [key: string]: unknown;
}

/** POST /users (StoreUserRequest). */
export interface CreateUserPayload {
    name: string;
    email: string;
    phone: string | null;
    password: string;
    /** Ignored by the API today; validated client-side. */
    password_confirmation?: string;
    status?: UserStatus | null;
    /** Role names; requires users.manage. */
    roles?: string[];
}

/** PUT /users/{id} (UpdateUserRequest) — profile fields only. */
export interface UpdateUserPayload {
    name: string;
    email: string;
    phone: string | null;
}

/** GET /users?filter[...] keys allowed by UserService::paginate. */
export interface UserListFilters {
    status?: UserStatus | null;
    role?: string | null;
}

/* ------------------------------------------------------------------ *
 * Roles & permissions
 * ------------------------------------------------------------------ */

export interface RoleCan {
    /** Rename (never for system roles). */
    edit: boolean;
    /** Delete (never for system roles). */
    delete: boolean;
    /** Edit the permission matrix (never for Super Admin). */
    manage_permissions: boolean;
}

/** GET /roles, /roles/{id} (RoleResource). */
export interface Role {
    id: number;
    name: string;
    is_system: boolean;
    is_super_admin: boolean;
    users_count?: number;
    permissions_count?: number;
    /** Permission names (only on GET /roles/{id} and mutation responses). */
    permissions?: string[];
    created_at: string | null;
    updated_at: string | null;
    can?: RoleCan;
}

export interface PermissionAction {
    key: string;
    label: string;
}

export interface PermissionModule {
    key: string;
    label: string;
    /** action key → permission name, e.g. { view: 'courses.view' }. */
    permissions: Record<string, string>;
}

export interface PermissionGroup {
    name: string;
    modules: PermissionModule[];
}

/** GET /permissions. */
export interface PermissionMatrix {
    actions: PermissionAction[];
    groups: PermissionGroup[];
}

/* ------------------------------------------------------------------ *
 * Audit trail
 * ------------------------------------------------------------------ */

export interface AuditUser {
    id: number;
    name: string;
    email: string;
}

/** GET /audit-logs, /audit-logs/{id} (AuditLogResource). */
export interface AuditLog {
    id: number;
    event: string;
    event_label: string;
    /** Short model name, e.g. "Invoice". */
    auditable_type: string | null;
    auditable_id: number | string | null;
    /** "Invoice #12", or null for events without a subject. */
    subject: string | null;
    user?: AuditUser | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    meta: Record<string, unknown> | null;
    ip_address: string | null;
    user_agent: string | null;
    url: string | null;
    created_at: string | null;
}

/* ------------------------------------------------------------------ *
 * Login activity
 * ------------------------------------------------------------------ */

export type LoginStatus = 'success' | 'failed' | 'blocked' | 'logout';

/** GET /login-activities (LoginActivityResource). */
export interface LoginActivity {
    id: number;
    user_id: number | null;
    user?: AuditUser | null;
    email: string;
    status: LoginStatus;
    status_label: string;
    reason: string | null;
    reason_label: string | null;
    ip_address: string | null;
    user_agent: string | null;
    browser: string | null;
    platform: string | null;
    device: string | null;
    created_at: string | null;
}
