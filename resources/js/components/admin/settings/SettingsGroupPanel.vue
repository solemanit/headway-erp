<script setup lang="ts">
import { RotateCcw, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { updateSettings } from '@/api/settings';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import { useForm } from '@/composables/useForm';
import type {
    PaymentAccountOption,
    SettingItem,
    SettingValue,
    SettingsGroups,
} from '@/types/settings';
import { cn } from '@/utils/cn';
import { pluralize } from '@/utils/format';
import DocumentTypesField from './DocumentTypesField.vue';
import LogoSetting from './LogoSetting.vue';
import PaymentMethodAccountsField from './PaymentMethodAccountsField.vue';
import SettingField from './SettingField.vue';
import {
    GROUP_DESCRIPTIONS,
    buildSettingsPayload,
    changedSettingKeys,
    draftFromItems,
    fieldConfig,
    mergeServerValues,
    resolveControl,
    settingError,
    unmatchedErrors,
    type SettingDraft,
} from './settingsForm';

/** One settings tab: its own form, saved with PUT /settings (changed keys only). */
const props = withDefaults(
    defineProps<{
        group: string;
        label: string;
        items: readonly SettingItem[];
        readonly?: boolean;
        paymentAccounts?: readonly PaymentAccountOption[];
        paymentAccountsLoading?: boolean;
        paymentAccountsUnavailable?: boolean;
        imageMaxSizeMb?: number;
        instituteName?: string;
    }>(),
    {
        readonly: false,
        paymentAccounts: () => [],
        paymentAccountsLoading: false,
        paymentAccountsUnavailable: false,
        imageMaxSizeMb: 2,
        instituteName: '',
    },
);

const emit = defineEmits<{
    dirty: [dirty: boolean];
    saved: [groups: SettingsGroups];
    'logo-uploaded': [url: string | null];
    'logo-removed': [groups: SettingsGroups];
}>();

const form = useForm<SettingDraft>(draftFromItems(props.items));

function draft(): SettingDraft {
    return form.data as SettingDraft;
}

function valueOf(key: string): SettingValue {
    return draft()[key] ?? null;
}

function setValue(key: string, value: SettingValue | undefined): void {
    draft()[key] = value ?? null;
}

function replaceDraft(next: SettingDraft): void {
    const target = draft();
    for (const key of Object.keys(target)) {
        if (!(key in next)) {
            Reflect.deleteProperty(target, key);
        }
    }
    for (const [key, value] of Object.entries(next)) {
        target[key] = value;
    }
}

const changedKeys = computed(() => changedSettingKeys(props.items, draft()));
const isDirty = computed(() => changedKeys.value.length > 0);

watch(isDirty, (dirty) => emit('dirty', dirty), { immediate: true });

/** Keys sent in the last successful save (they follow the server afterwards). */
let lastSaved: string[] = [];

watch(
    () => props.items,
    (next, previous) => {
        const merged = mergeServerValues(
            previous ?? [],
            next,
            draft(),
            lastSaved,
        );
        lastSaved = [];
        replaceDraft(merged);
        form.setDefaults(draftFromItems(next));
    },
);

const itemKeys = computed(() => props.items.map((item) => item.key));
const generalErrors = computed(() =>
    unmatchedErrors(form.errors, itemKeys.value),
);

function errorFor(key: string): string | undefined {
    return settingError(form.errors, key);
}

function isFull(item: SettingItem): boolean {
    const control = resolveControl(item);
    return (
        fieldConfig(item.key).full === true ||
        control === 'json' ||
        control === 'logo' ||
        control === 'payment-accounts' ||
        control === 'document-types'
    );
}

async function save(): Promise<void> {
    if (props.readonly || !isDirty.value || form.processing) {
        return;
    }
    const payload = buildSettingsPayload(props.items, draft());
    const keys = Object.keys(payload);
    await form.submit(() => updateSettings(payload), {
        successMessage: `${props.label} settings saved.`,
        onSuccess: (response) => {
            lastSaved = keys;
            emit('saved', response.data);
        },
    });
}

function discard(): void {
    replaceDraft(draftFromItems(props.items));
    form.clearErrors();
}

function logoUrl(item: SettingItem): string | null {
    return typeof item.value === 'string' && item.value !== ''
        ? item.value
        : null;
}

defineExpose({ save, discard, isDirty });
</script>

<template>
    <AppCard
        :title="`${label} settings`"
        :description="GROUP_DESCRIPTIONS[group]"
        heading-level="h2"
        :data-group="group"
    >
        <template v-if="!readonly && isDirty" #actions>
            <AppBadge tone="warning" dot>
                {{ pluralize(changedKeys.length, 'unsaved change') }}
            </AppBadge>
        </template>

        <form :id="`settings-form-${group}`" novalidate @submit.prevent="save">
            <AppAlert
                v-if="generalErrors.length > 0"
                variant="error"
                title="Some settings could not be saved"
                class="mb-5"
            >
                <ul class="list-disc space-y-0.5 pl-4">
                    <li v-for="message in generalErrors" :key="message">
                        {{ message }}
                    </li>
                </ul>
            </AppAlert>

            <div class="grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2">
                <div
                    v-for="item in items"
                    :key="item.key"
                    :class="cn(isFull(item) && 'md:col-span-2')"
                    :data-setting="item.key"
                >
                    <LogoSetting
                        v-if="resolveControl(item) === 'logo'"
                        :label="item.label"
                        :url="logoUrl(item)"
                        :max-size-mb="imageMaxSizeMb"
                        :readonly="readonly"
                        :institute-name="instituteName"
                        @uploaded="emit('logo-uploaded', $event)"
                        @removed="emit('logo-removed', $event)"
                    />
                    <PaymentMethodAccountsField
                        v-else-if="resolveControl(item) === 'payment-accounts'"
                        :model-value="valueOf(item.key)"
                        :label="item.label"
                        :accounts="paymentAccounts"
                        :loading="paymentAccountsLoading"
                        :unavailable="paymentAccountsUnavailable"
                        :errors="form.errors"
                        :readonly="readonly"
                        @update:model-value="setValue(item.key, $event)"
                    />
                    <DocumentTypesField
                        v-else-if="resolveControl(item) === 'document-types'"
                        :model-value="valueOf(item.key)"
                        :label="item.label"
                        :error="errorFor(item.key)"
                        :readonly="readonly"
                        @update:model-value="setValue(item.key, $event)"
                    />
                    <SettingField
                        v-else
                        :model-value="valueOf(item.key)"
                        :item="item"
                        :error="errorFor(item.key)"
                        :readonly="readonly"
                        @update:model-value="setValue(item.key, $event)"
                    />
                </div>
            </div>
        </form>

        <template v-if="!readonly" #footer>
            <div class="flex flex-wrap items-center justify-end gap-3">
                <p
                    class="mr-auto text-theme-xs text-gray-500 dark:text-gray-400"
                    aria-live="polite"
                >
                    {{
                        isDirty
                            ? `${pluralize(changedKeys.length, 'setting')} changed. Only changed settings are saved.`
                            : 'All changes saved.'
                    }}
                </p>
                <AppButton
                    variant="outline"
                    :icon="RotateCcw"
                    :disabled="!isDirty || form.processing"
                    @click="discard"
                    >Discard</AppButton
                >
                <AppButton
                    type="submit"
                    :form="`settings-form-${group}`"
                    :icon="Save"
                    :loading="form.processing"
                    :disabled="!isDirty"
                    >Save changes</AppButton
                >
            </div>
        </template>
    </AppCard>
</template>
