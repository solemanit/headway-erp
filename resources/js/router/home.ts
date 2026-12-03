import {
    filterNavigation,
    flattenNavigation,
    navigation,
    type PermissionChecker,
} from '@/config/navigation';

/**
 * Landing page for a user: the dashboard when permitted, otherwise the first
 * page they can open (custom roles without dashboard.view), else the profile.
 */
export function homePath(can: PermissionChecker): string {
    if (can('dashboard.view')) {
        return '/';
    }
    const first = flattenNavigation(filterNavigation(navigation, can))[0];

    return first?.to ?? '/profile';
}
