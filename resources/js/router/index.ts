import {
    createRouter,
    createWebHistory,
    type RouteRecordRaw,
    type Router,
    type RouterHistory,
} from 'vue-router';
import { installGuards } from './guards';

/**
 * Every router/modules/*.ts default-exports RouteRecordRaw[] (lazy pages).
 * Module agents add their own file; nothing here needs to change.
 */
const modules = import.meta.glob<{ default: RouteRecordRaw[] }>(
    './modules/*.ts',
    { eager: true },
);

export const routes: RouteRecordRaw[] = Object.keys(modules)
    .sort()
    .flatMap((path) => modules[path]?.default ?? []);

export function createAppRouter(
    history: RouterHistory = createWebHistory(),
): Router {
    const router = createRouter({
        history,
        routes,
        scrollBehavior(to, from, savedPosition) {
            if (savedPosition) {
                return savedPosition;
            }
            if (to.hash) {
                return { el: to.hash, behavior: 'smooth' };
            }
            // Query-only changes (filters, pagination, tabs) keep the scroll position.
            if (to.path === from.path) {
                return false;
            }
            return { top: 0 };
        },
    });
    installGuards(router);

    return router;
}
