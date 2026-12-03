<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';
import { computed, useId } from 'vue';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { firstError, type FieldError } from '@/components/ui/types';
import type { Role } from '@/types/admin';
import { cn } from '@/utils/cn';
import { pluralize } from '@/utils/format';

/** Checkbox list of roles (v-model = role names). */
const props = withDefaults(
    defineProps<{
        roles: readonly Role[];
        label?: string;
        description?: string;
        loading?: boolean;
        /** Why the roles could not be loaded. */
        loadError?: string | null;
        error?: FieldError;
        disabled?: boolean;
    }>(),
    { label: 'Roles', loadError: null },
);

const model = defineModel<string[]>({ default: () => [] });

const groupId = `roles-${useId()}`;
const message = computed(() => firstError(props.error));

function isChecked(name: string): boolean {
    return model.value.includes(name);
}

function setChecked(name: string, checked: boolean): void {
    const without = model.value.filter((role) => role !== name);
    model.value = checked ? [...without, name] : without;
}

function roleDescription(role: Role): string {
    if (role.is_super_admin) {
        return 'Unrestricted access to everything, including other Super Admins.';
    }
    const parts: string[] = [];
    if (typeof role.permissions_count === 'number') {
        parts.push(pluralize(role.permissions_count, 'permission'));
    }
    if (typeof role.users_count === 'number') {
        parts.push(pluralize(role.users_count, 'user'));
    }
    return parts.join(' · ');
}
</script>

<template>
    <fieldset
        :aria-describedby="message ? `${groupId}-error` : undefined"
        class="min-w-0"
    >
        <legend
            class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400"
        >
            {{ label }}
        </legend>
        <p
            v-if="description"
            class="mb-3 text-theme-xs text-gray-500 dark:text-gray-400"
        >
            {{ description }}
        </p>

        <div v-if="loading" class="space-y-2" aria-busy="true">
            <SkeletonBlock v-for="row in 4" :key="row" class="h-14 w-full" />
        </div>
        <AppAlert v-else-if="loadError" variant="warning">
            {{ loadError }}
        </AppAlert>
        <p
            v-else-if="roles.length === 0"
            class="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
        >
            No roles available.
        </p>
        <ul v-else class="space-y-2">
            <li
                v-for="role in roles"
                :key="role.id"
                :class="
                    cn(
                        'rounded-xl border px-4 py-3 transition-colors',
                        isChecked(role.name)
                            ? 'border-brand-300 bg-brand-25 dark:border-brand-800 dark:bg-brand-500/10'
                            : 'border-gray-200 dark:border-gray-800',
                    )
                "
            >
                <FormCheckbox
                    :model-value="isChecked(role.name)"
                    :disabled="disabled"
                    :description="roleDescription(role) || undefined"
                    @update:model-value="
                        (checked: boolean) => setChecked(role.name, checked)
                    "
                >
                    <span
                        class="inline-flex flex-wrap items-center gap-2 font-medium text-gray-800 dark:text-white/90"
                    >
                        {{ role.name }}
                        <AppBadge
                            v-if="role.is_super_admin"
                            tone="brand"
                            :icon="ShieldCheck"
                            >Full access</AppBadge
                        >
                        <AppBadge v-else-if="role.is_system" tone="gray"
                            >System</AppBadge
                        >
                    </span>
                </FormCheckbox>
            </li>
        </ul>
        <p
            v-if="message"
            :id="`${groupId}-error`"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ message }}
        </p>
    </fieldset>
</template>
