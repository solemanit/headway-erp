<script setup lang="ts">
import { Check, ChevronDown, ListFilter } from '@lucide/vue';
import {
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuItemIndicator,
    DropdownMenuPortal,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuRoot,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from 'reka-ui';
import { computed } from 'vue';
import { cn } from '@/utils/cn';
import { normalizeOptions, type SelectOptionInput } from './types';
import { MENU_ITEM, POPOVER_PANEL } from './variants';

type Value = string | number;

/**
 * Compact filter button for list toolbars: "Status: Active".
 * <FilterDropdown v-model="table.params.filter.status" label="Status" :options="statusOptions" />
 * With `multiple`, the model is an array (sent as a comma list).
 */
const props = withDefaults(
    defineProps<{
        label: string;
        options: readonly SelectOptionInput[];
        multiple?: boolean;
        /** Text when nothing is selected. */
        allLabel?: string;
        disabled?: boolean;
        class?: string;
    }>(),
    { allLabel: 'All' },
);

const model = defineModel<Value | Value[] | null | undefined>();

const normalized = computed(() => normalizeOptions(props.options));

const selected = computed<Value[]>(() => {
    const value = model.value;
    if (value === null || value === undefined || value === '') {
        return [];
    }
    if (Array.isArray(value)) {
        return value;
    }
    // Values restored from the URL arrive as strings ("1,2").
    return props.multiple && typeof value === 'string'
        ? value.split(',').filter(Boolean)
        : [value];
});

function matches(option: Value, value: Value): boolean {
    return String(option) === String(value);
}

const summary = computed(() => {
    if (selected.value.length === 0) {
        return props.allLabel;
    }
    if (selected.value.length === 1) {
        const value = selected.value[0] as Value;
        return (
            normalized.value.find((option) => matches(option.value, value))
                ?.label ?? String(value)
        );
    }
    return `${selected.value.length} selected`;
});

const radioValue = computed(() =>
    selected.value[0] === undefined ? '' : String(selected.value[0]),
);

function selectSingle(value: unknown): void {
    const match = normalized.value.find(
        (option) => String(option.value) === String(value),
    );
    model.value = match ? match.value : null;
}

function toggle(value: Value, checked: boolean): void {
    const current = selected.value.filter((item) => !matches(item, value));
    model.value = checked ? [...current, value] : current;
}

function clear(): void {
    model.value = props.multiple ? [] : null;
}
</script>

<template>
    <DropdownMenuRoot :modal="false">
        <DropdownMenuTrigger
            :disabled="disabled"
            :class="
                cn(
                    'inline-flex h-11 items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 text-sm text-gray-700 shadow-theme-xs transition-colors hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-60 data-[state=open]:border-brand-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-white/5',
                    selected.length > 0 &&
                        'border-brand-300 bg-brand-25 dark:border-brand-800 dark:bg-brand-500/10',
                    props.class,
                )
            "
            :aria-label="`${label}: ${summary}`"
        >
            <ListFilter
                class="size-4 text-gray-500 dark:text-gray-400"
                aria-hidden="true"
            />
            <span class="text-gray-500 dark:text-gray-400">{{ label }}:</span>
            <span
                class="max-w-40 truncate font-medium text-gray-800 dark:text-white/90"
                >{{ summary }}</span
            >
            <ChevronDown
                class="size-4 text-gray-500 dark:text-gray-400"
                aria-hidden="true"
            />
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent
                align="start"
                :side-offset="6"
                :class="
                    cn(
                        POPOVER_PANEL,
                        'custom-scrollbar max-h-80 min-w-52 overflow-y-auto p-1',
                    )
                "
            >
                <template v-if="multiple">
                    <DropdownMenuCheckboxItem
                        v-for="option in normalized"
                        :key="option.value"
                        :model-value="
                            selected.some((value) =>
                                matches(value, option.value),
                            )
                        "
                        :disabled="option.disabled"
                        :class="cn(MENU_ITEM, 'pr-9')"
                        @update:model-value="
                            (checked: boolean) => toggle(option.value, checked)
                        "
                        @select.prevent
                    >
                        {{ option.label }}
                        <DropdownMenuItemIndicator
                            class="absolute right-3 text-brand-500"
                        >
                            <Check class="size-4" aria-hidden="true" />
                        </DropdownMenuItemIndicator>
                    </DropdownMenuCheckboxItem>
                </template>
                <DropdownMenuRadioGroup
                    v-else
                    :model-value="radioValue"
                    @update:model-value="selectSingle"
                >
                    <DropdownMenuRadioItem
                        v-for="option in normalized"
                        :key="option.value"
                        :value="String(option.value)"
                        :disabled="option.disabled"
                        :class="cn(MENU_ITEM, 'pr-9')"
                    >
                        {{ option.label }}
                        <DropdownMenuItemIndicator
                            class="absolute right-3 text-brand-500"
                        >
                            <Check class="size-4" aria-hidden="true" />
                        </DropdownMenuItemIndicator>
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                <template v-if="selected.length > 0">
                    <DropdownMenuSeparator
                        class="my-1 h-px bg-gray-100 dark:bg-gray-800"
                    />
                    <DropdownMenuItem
                        :class="
                            cn(MENU_ITEM, 'text-gray-500 dark:text-gray-400')
                        "
                        @select="clear"
                    >
                        Clear filter
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
