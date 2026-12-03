/// <reference types="vite/client" />

import 'axios';
import 'vue-router';
import type { PermissionInput } from '@/stores/auth';

export type AppLayout = 'admin' | 'auth' | 'blank';

export interface RouteBreadcrumb {
    label: string;
    to?: string;
}

declare global {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME?: string;
    }
}

declare module 'vue-router' {
    interface RouteMeta {
        /** Page title, used for document.title and breadcrumbs. */
        title?: string;
        /** Required permission(s); an array means "any of". */
        permission?: string | string[];
        /** Only reachable while signed out (login, password reset). */
        guest?: boolean;
        /** Reachable whether or not the user is signed in (e.g. 404). */
        public?: boolean;
        /** Layout wrapper rendered by App.vue (default: admin). */
        layout?: AppLayout;
        /** Explicit breadcrumb trail (otherwise derived from the path). */
        breadcrumb?: RouteBreadcrumb[];
    }
}

declare module 'axios' {
    interface AxiosRequestConfig {
        /** Suppress the global error toasts for this request. */
        silent?: boolean;
        /** Do not redirect to /login when this request returns 401. */
        skipAuthRedirect?: boolean;
        /** Internal: marks a request already retried after a CSRF refresh. */
        _csrfRetried?: boolean;
    }
}

declare module 'vue' {
    interface ComponentCustomProperties {
        /** Permission check usable in any template: `$can('courses.create')`. */
        $can: (permission: PermissionInput) => boolean;
    }
}
