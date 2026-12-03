<script setup lang="ts">
import {
    BellRing,
    Building2,
    FileStack,
    Globe,
    Hash,
    Lock,
    Percent,
    Receipt,
    RotateCcw,
    Settings,
    SlidersHorizontal,
    TriangleAlert,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    type Component,
} from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { fetchPaymentAccountOptions, fetchSettings } from '@/api/settings';
import { adminErrorMessage } from '@/components/admin/errors';
import SettingsGroupPanel from '@/components/admin/settings/SettingsGroupPanel.vue';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import type { TabItem } from '@/components/ui/types';
import { useConfirm } from '@/composables/useConfirm';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import type {
    PaymentAccountOption,
    SettingsGroups,
    SettingItem,
} from '@/types/settings';

const auth = useAuthStore();
const settingsStore = useSettingsStore();
const { confirm } = useConfirm();

const canManage = computed(() => auth.can('settings.manage'));

/* ---------------- Settings ---------------- */

const groups = shallowRef<SettingsGroups | null>(null);
const loading = ref(true);
const error = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const response = await fetchSettings();
        groups.value = response.data;
    } catch (caught: unknown) {
        error.value = adminErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

const GROUP_ICONS: Record<string, Component> = {
    general: Building2,
    localization: Globe,
    numbering: Hash,
    finance: Receipt,
    tax: Percent,
    documents: FileStack,
    notifications: BellRing,
};

const dirty = ref<Record<string, boolean>>({});
const activeTab = ref<string>();

const groupEntries = computed(() =>
    Object.entries(groups.value ?? {}).filter(
        ([, group]) => group.settings.length > 0,
    ),
);

const tabs = computed<TabItem[]>(() =>
    groupEntries.value.map(([key, group]) => ({
        value: key,
        label: group.label,
        icon: GROUP_ICONS[key] ?? SlidersHorizontal,
        badge: dirty.value[key] ? 'Unsaved' : undefined,
    })),
);

const dirtyGroups = computed(() =>
    groupEntries.value
        .filter(([key]) => dirty.value[key] === true)
        .map(([, group]) => group.label),
);

function setDirty(group: string, value: boolean): void {
    if ((dirty.value[group] ?? false) !== value) {
        dirty.value = { ...dirty.value, [group]: value };
    }
}

function findItem(key: string): SettingItem | undefined {
    for (const [, group] of groupEntries.value) {
        const item = group.settings.find((setting) => setting.key === key);
        if (item) {
            return item;
        }
    }
    return undefined;
}

const imageMaxSizeMb = computed(() => {
    const value = Number(findItem('image_max_size_mb')?.value);
    return Number.isFinite(value) && value > 0 ? value : 2;
});

const instituteName = computed(() => {
    const value = findItem('institute_name')?.value;
    return typeof value === 'string' ? value : settingsStore.instituteName;
});

/** Public settings (branding, currency, date format) power the whole shell. */
function refreshPublicSettings(): void {
    void settingsStore.load(true);
}

function onSaved(next: SettingsGroups): void {
    groups.value = next;
    refreshPublicSettings();
}

function onLogoUploaded(url: string | null): void {
    const current = groups.value;
    if (current) {
        const next: SettingsGroups = {};
        for (const [key, group] of Object.entries(current)) {
            next[key] = group.settings.some((item) => item.type === 'file')
                ? {
                      ...group,
                      settings: group.settings.map((item) =>
                          item.key === 'logo_path'
                              ? { ...item, value: url }
                              : item,
                      ),
                  }
                : group;
        }
        groups.value = next;
    }
    settingsStore.apply({ logo_url: url });
    refreshPublicSettings();
}

function onLogoRemoved(next: SettingsGroups): void {
    groups.value = next;
    settingsStore.apply({ logo_url: null });
    refreshPublicSettings();
}

/* ---------------- Payment-method accounts (Accounting module) ---------------- */

const paymentAccounts = shallowRef<PaymentAccountOption[]>([]);
const paymentAccountsLoading = ref(false);
const paymentAccountsUnavailable = ref(false);

async function loadPaymentAccounts(): Promise<void> {
    paymentAccountsLoading.value = true;
    try {
        const response = await fetchPaymentAccountOptions();
        const options = Array.isArray(response.data)
            ? response.data.filter(
                  (option) =>
                      typeof option.code === 'string' && option.code !== '',
              )
            : [];
        paymentAccounts.value = options;
        paymentAccountsUnavailable.value = options.length === 0;
    } catch {
        // Endpoint missing (404), not permitted (403) or failing: type codes instead.
        paymentAccounts.value = [];
        paymentAccountsUnavailable.value = true;
    } finally {
        paymentAccountsLoading.value = false;
    }
}

/* ---------------- Unsaved-changes guard ---------------- */

const hasUnsaved = computed(() => dirtyGroups.value.length > 0);

onBeforeRouteLeave(() => {
    if (!hasUnsaved.value) {
        return true;
    }
    return confirm({
        title: 'Discard unsaved changes?',
        message: `You have unsaved changes in ${dirtyGroups.value.join(', ')}. Leave without saving?`,
        confirmText: 'Discard changes',
        cancelText: 'Keep editing',
        variant: 'warning',
        icon: TriangleAlert,
    });
});

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (hasUnsaved.value) {
        event.preventDefault();
    }
}

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    void load();
    if (canManage.value) {
        void loadPaymentAccounts();
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
});
</script>

<template>
    <div>
        <PageHeader
            title="Settings"
            description="Institute profile, localization, document numbering, finance, tax, uploads and notifications."
        />

        <AppAlert
            v-if="!canManage && !error"
            variant="info"
            :icon="Lock"
            title="Read-only access"
            class="mb-6"
        >
            You can view the system settings but not change them. Ask an
            administrator with the “Settings: Manage” permission to make
            changes.
        </AppAlert>

        <!-- Loading -->
        <div v-if="loading && !groups" aria-busy="true" aria-live="polite">
            <span class="sr-only">Loading settings…</span>
            <div
                class="mb-6 flex gap-6 overflow-hidden border-b border-gray-200 pb-3 dark:border-gray-800"
            >
                <SkeletonBlock
                    v-for="index in 6"
                    :key="index"
                    class="h-5 w-24 shrink-0"
                />
            </div>
            <AppCard>
                <SkeletonBlock class="mb-2 h-5 w-48" />
                <SkeletonBlock class="mb-6 h-4 w-80 max-w-full" />
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div v-for="index in 6" :key="index" class="space-y-2">
                        <SkeletonBlock class="h-4 w-28" />
                        <SkeletonBlock class="h-11 w-full" rounded="lg" />
                    </div>
                </div>
            </AppCard>
        </div>

        <!-- Error -->
        <AppCard v-else-if="error && !groups">
            <EmptyState
                :icon="Settings"
                title="Settings could not be loaded"
                :description="error"
            >
                <AppButton variant="outline" :icon="RotateCcw" @click="load"
                    >Try again</AppButton
                >
            </EmptyState>
        </AppCard>

        <!-- Empty -->
        <AppCard v-else-if="groupEntries.length === 0">
            <EmptyState
                :icon="Settings"
                title="No settings available"
                description="The server returned no setting groups."
            />
        </AppCard>

        <AppTabs
            v-else
            v-model="activeTab"
            :tabs="tabs"
            sync-query="tab"
            keep-alive
        >
            <template v-for="[key, group] in groupEntries" #[key]>
                <SettingsGroupPanel
                    :group="key"
                    :label="group.label"
                    :items="group.settings"
                    :readonly="!canManage"
                    :payment-accounts="paymentAccounts"
                    :payment-accounts-loading="paymentAccountsLoading"
                    :payment-accounts-unavailable="paymentAccountsUnavailable"
                    :image-max-size-mb="imageMaxSizeMb"
                    :institute-name="instituteName"
                    @dirty="setDirty(key, $event)"
                    @saved="onSaved"
                    @logo-uploaded="onLogoUploaded"
                    @logo-removed="onLogoRemoved"
                />
            </template>
        </AppTabs>
    </div>
</template>
