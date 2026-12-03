import { computed, type ComputedRef } from 'vue';
import {
    filterNavigation,
    flattenNavigation,
    navigation,
    type FlatNavItem,
    type NavSection,
} from '@/config/navigation';
import { useAuthStore } from '@/stores/auth';

export interface UseNavigation {
    /** Sidebar sections the current user may see. */
    sections: ComputedRef<NavSection[]>;
    /** Every permitted link, flattened (quick navigation, dashboard shortcuts). */
    links: ComputedRef<FlatNavItem[]>;
}

export function useNavigation(): UseNavigation {
    const auth = useAuthStore();
    const sections = computed(() => {
        // Touch reactive permission state so the computed re-evaluates on change.
        void auth.permissions;
        void auth.isSuperAdmin;
        return filterNavigation(navigation, (permission) =>
            auth.can(permission),
        );
    });
    const links = computed(() => flattenNavigation(sections.value));

    return { sections, links };
}
