import type {
    RouteLocationNormalized,
    RouteLocationRaw,
    Router,
} from 'vue-router';
import {
    finishRouteProgress,
    startRouteProgress,
} from '@/composables/useRouteProgress';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import { homePath } from './home';

/** Only same-app paths are accepted as post-login redirect targets. */
export function safeRedirect(value: unknown): string | null {
    const target = Array.isArray(value) ? value[0] : value;
    if (
        typeof target !== 'string' ||
        !target.startsWith('/') ||
        target.startsWith('//')
    ) {
        return null;
    }
    if (target.startsWith('/login')) {
        return null;
    }
    return target;
}

/** "Courses · Headway IT" */
export function applyDocumentTitle(
    title: string | undefined,
    instituteName: string,
): void {
    if (typeof document !== 'undefined') {
        document.title = title ? `${title} · ${instituteName}` : instituteName;
    }
}

/**
 * Navigation guard logic (exported for unit tests):
 * 1. resolve the session once (GET /auth/me);
 * 2. guest-only pages redirect signed-in users away;
 * 3. protected pages redirect guests to /login?redirect=…;
 * 4. meta.permission (any of) → /403 when missing.
 */
export async function authGuard(
    to: RouteLocationNormalized,
): Promise<true | RouteLocationRaw> {
    const auth = useAuthStore();

    if (!auth.hydrated) {
        try {
            await auth.fetchMe();
        } catch {
            // Network/server failure: treated as signed out below; the login page explains.
        }
    }

    if (to.meta.guest) {
        if (auth.isAuthenticated) {
            return (
                safeRedirect(to.query.redirect) ??
                homePath((permission) => auth.can(permission))
            );
        }
        return true;
    }

    if (to.meta.public) {
        return true;
    }

    if (!auth.isAuthenticated) {
        return {
            name: 'login',
            query: to.fullPath !== '/' ? { redirect: to.fullPath } : {},
        };
    }

    if (to.meta.permission && !auth.can(to.meta.permission)) {
        // Users without dashboard access land on the first page they may open.
        if (to.name === 'dashboard') {
            const home = homePath((permission) => auth.can(permission));
            if (home !== '/') {
                return home;
            }
        }
        return { name: 'forbidden', query: { from: to.fullPath } };
    }

    return true;
}

/** Install guards, document title updates, progress bar and chunk-error recovery. */
export function installGuards(router: Router): void {
    router.beforeEach(async (to) => {
        startRouteProgress();
        const result = await authGuard(to);
        if (result !== true) {
            finishRouteProgress();
        }
        return result;
    });

    router.afterEach((to) => {
        finishRouteProgress();
        applyDocumentTitle(to.meta.title, useSettingsStore().instituteName);
    });

    router.onError((error, to) => {
        finishRouteProgress();
        // A new deployment replaced the lazy chunks: reload to fetch fresh assets.
        const message = error instanceof Error ? error.message : String(error);
        if (
            /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module/i.test(
                message,
            )
        ) {
            window.location.assign(to.fullPath);
        }
    });
}
