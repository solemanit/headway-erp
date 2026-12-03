<script setup lang="ts">
import {
    Banknote,
    CreditCard,
    Landmark,
    Smartphone,
    Wallet,
} from '@lucide/vue';
import { computed, type Component } from 'vue';
import type { ValidationErrors } from '@/api/types';
import AppAlert from '@/components/ui/AppAlert.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import type { PaymentAccountOption, SettingValue } from '@/types/settings';
import {
    PAYMENT_METHODS,
    nestedSettingError,
    type PaymentMethodKey,
} from './settingsForm';

/**
 * `payment_method_accounts`: the ledger account (by CODE) debited for each
 * payment method. Accounts come from GET /accounts/options?postable=1&cash_like=1;
 * when that endpoint is unavailable the codes are typed in directly.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        accounts: readonly PaymentAccountOption[];
        loading?: boolean;
        /** Account options could not be loaded: fall back to code inputs. */
        unavailable?: boolean;
        errors?: ValidationErrors;
        readonly?: boolean;
    }>(),
    { loading: false, unavailable: false, errors: () => ({}), readonly: false },
);

const model = defineModel<SettingValue>({ default: null });

const KEY = 'payment_method_accounts';

const ICONS: Record<PaymentMethodKey, Component> = {
    cash: Banknote,
    bkash: Smartphone,
    nagad: Smartphone,
    bank_transfer: Landmark,
    card: CreditCard,
    other: Wallet,
};

const mapping = computed<Record<string, string>>(() => {
    const value = model.value;
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return {};
    }
    const result: Record<string, string> = {};
    for (const [method, code] of Object.entries(value)) {
        if (typeof code === 'string' || typeof code === 'number') {
            result[method] = String(code);
        }
    }
    return result;
});

function accountLabel(account: PaymentAccountOption): string {
    return account.label.includes(account.code)
        ? account.label
        : `${account.code} · ${account.label}`;
}

const options = computed(() =>
    props.accounts.map((account) => ({
        value: account.code,
        label: accountLabel(account),
        description: account.sub_type
            ? String(account.sub_type).replace(/_/g, ' ')
            : undefined,
    })),
);

const knownCodes = computed(
    () => new Set(props.accounts.map((account) => account.code)),
);

function optionsFor(method: string): typeof options.value {
    const code = mapping.value[method];
    if (!code || knownCodes.value.has(code)) {
        return options.value;
    }
    // Keep a saved code visible even when it is not in the eligible list.
    return [
        {
            value: code,
            label: `${code} (not in the eligible list)`,
            description: undefined,
        },
        ...options.value,
    ];
}

function update(method: string, code: unknown): void {
    const text =
        typeof code === 'string' || typeof code === 'number'
            ? String(code).trim()
            : '';
    model.value = { ...mapping.value, [method]: text };
}

const ownError = computed(() => props.errors[KEY]?.[0]);
const useInputs = computed(() => props.unavailable && !props.loading);
</script>

<template>
    <fieldset class="min-w-0">
        <legend
            class="mb-1.5 text-sm font-medium text-gray-700 dark:text-gray-400"
        >
            {{ label }}
        </legend>
        <p class="mb-3 text-theme-xs text-gray-500 dark:text-gray-400">
            Receipts for each payment method are debited to this ledger account.
        </p>

        <AppAlert v-if="useInputs" variant="warning" class="mb-3">
            The chart of accounts could not be loaded, so enter the account
            codes directly (e.g. 1110). The server checks that each code is an
            active, postable account.
        </AppAlert>

        <p
            v-if="ownError"
            class="mb-3 text-theme-xs text-error-500"
            role="alert"
        >
            {{ ownError }}
        </p>

        <div
            class="divide-y divide-gray-100 rounded-xl border border-gray-200 dark:divide-gray-800 dark:border-gray-800"
        >
            <div
                v-for="method in PAYMENT_METHODS"
                :key="method.value"
                class="grid grid-cols-1 items-start gap-2 px-4 py-3 sm:grid-cols-[11rem_1fr] sm:items-center sm:gap-4"
                :data-method="method.value"
            >
                <span
                    class="flex items-center gap-2.5 text-sm font-medium text-gray-800 dark:text-white/90"
                >
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400"
                        aria-hidden="true"
                    >
                        <component :is="ICONS[method.value]" class="size-4" />
                    </span>
                    {{ method.label }}
                </span>

                <FormInput
                    v-if="useInputs"
                    :id="`${KEY}-${method.value}`"
                    :model-value="mapping[method.value] ?? ''"
                    :label="`${method.label} account code`"
                    :error="nestedSettingError(errors, KEY, method.value)"
                    :readonly="readonly"
                    :maxlength="20"
                    placeholder="Account code"
                    hide-label
                    required
                    @update:model-value="update(method.value, $event)"
                />
                <FormSelect
                    v-else
                    :id="`${KEY}-${method.value}`"
                    :model-value="mapping[method.value] ?? null"
                    :options="optionsFor(method.value)"
                    :label="`${method.label} account`"
                    :error="nestedSettingError(errors, KEY, method.value)"
                    :disabled="readonly"
                    :loading="loading"
                    :initial-label="mapping[method.value]"
                    placeholder="Select an account"
                    empty-text="No eligible accounts"
                    searchable
                    hide-label
                    required
                    @update:model-value="update(method.value, $event)"
                />
            </div>
        </div>
    </fieldset>
</template>
