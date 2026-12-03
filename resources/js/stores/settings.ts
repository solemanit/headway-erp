import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { fetchPublicSettings } from '@/api/settings';
import type { PublicSettings } from '@/types/settings';
import { DEFAULT_CURRENCY_SYMBOL } from '@/utils/format';

/** Defaults from ARCHITECTURE §10, used until/unless the API responds. */
export const DEFAULT_PUBLIC_SETTINGS: PublicSettings = {
    institute_name:
        import.meta.env.VITE_APP_NAME &&
        import.meta.env.VITE_APP_NAME !== 'Laravel'
            ? import.meta.env.VITE_APP_NAME
            : 'Headway IT',
    institute_tagline: 'Professional IT Training Institute',
    logo_url: null,
    currency_code: 'BDT',
    currency_symbol: DEFAULT_CURRENCY_SYMBOL,
};

export const useSettingsStore = defineStore('settings', () => {
    const values = ref<PublicSettings>({ ...DEFAULT_PUBLIC_SETTINGS });
    const loaded = ref(false);
    const loading = ref(false);

    const instituteName = computed(
        () =>
            values.value.institute_name ||
            DEFAULT_PUBLIC_SETTINGS.institute_name,
    );
    const tagline = computed(() => values.value.institute_tagline ?? '');
    const logoUrl = computed(() => values.value.logo_url ?? null);
    const currencySymbol = computed(
        () => values.value.currency_symbol || DEFAULT_CURRENCY_SYMBOL,
    );
    const currencyCode = computed(() => values.value.currency_code || 'BDT');

    let pending: Promise<void> | null = null;

    /** Load public settings once (safe to call repeatedly). Failures keep defaults. */
    function load(force = false): Promise<void> {
        if (loaded.value && !force) {
            return Promise.resolve();
        }
        if (!pending) {
            loading.value = true;
            pending = fetchPublicSettings()
                .then((response) => {
                    apply(response.data);
                })
                .catch(() => {
                    // Branding falls back to the documented defaults.
                })
                .finally(() => {
                    loaded.value = true;
                    loading.value = false;
                    pending = null;
                });
        }

        return pending;
    }

    /** Merge new values (e.g. after an administrator updates settings or the logo). */
    function apply(next: Partial<PublicSettings> | null | undefined): void {
        if (!next) {
            return;
        }
        values.value = { ...values.value, ...next };
    }

    return {
        values,
        loaded,
        loading,
        instituteName,
        tagline,
        logoUrl,
        currencySymbol,
        currencyCode,
        load,
        apply,
    };
});
