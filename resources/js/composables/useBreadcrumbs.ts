import { computed, type ComputedRef } from 'vue';
import {
    useRoute,
    useRouter,
    type RouteLocationNormalizedLoaded,
    type Router,
} from 'vue-router';
import { humanize } from '@/utils/format';

export interface BreadcrumbItem {
    label: string;
    to?: string;
}

const HOME: BreadcrumbItem = { label: 'Dashboard', to: '/' };

/**
 * Derive a breadcrumb trail from the path: each prefix that resolves to a
 * real route contributes its meta.title (or a humanised segment).
 */
export function deriveBreadcrumbs(
    route: RouteLocationNormalizedLoaded,
    router: Router,
): BreadcrumbItem[] {
    if (route.meta.breadcrumb) {
        return [HOME, ...route.meta.breadcrumb];
    }
    if (route.path === '/' || route.name === 'not-found') {
        return [];
    }

    const segments = route.path.split('/').filter(Boolean);
    const trail: BreadcrumbItem[] = [HOME];

    segments.forEach((segment, index) => {
        const path = `/${segments.slice(0, index + 1).join('/')}`;
        const isLast = index === segments.length - 1;
        if (isLast) {
            trail.push({ label: route.meta.title ?? humanize(segment) });
            return;
        }
        const resolved = router.resolve(path);
        const matched =
            resolved.matched.length > 0 && resolved.name !== 'not-found';
        if (matched) {
            trail.push({
                label: resolved.meta.title ?? humanize(segment),
                to: path,
            });
        } else if (!/^\d+$/.test(segment)) {
            trail.push({ label: humanize(segment) });
        }
    });

    return trail;
}

export function useBreadcrumbs(): ComputedRef<BreadcrumbItem[]> {
    const route = useRoute();
    const router = useRouter();

    return computed(() => deriveBreadcrumbs(route, router));
}
