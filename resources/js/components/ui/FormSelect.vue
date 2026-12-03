<script setup lang="ts">
import { Check, ChevronDown, LoaderCircle, X } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
    SelectContent,
    SelectItem,
    SelectItemIndicator,
    SelectItemText,
    SelectPortal,
    SelectRoot,
    SelectTrigger,
    SelectViewport,
} from 'reka-ui';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { cn } from '@/utils/cn';
import FormField from './FormField.vue';
import {
    normalizeOptions,
    type FieldError,
    type NormalizedOption,
    type SelectOptionInput,
} from './types';
import { inputClasses, MENU_ITEM, POPOVER_PANEL } from './variants';

type Value = string | number;
type ModelValue = Value | Value[] | null | undefined;

/**
 * Select box built on reka-ui. Accepts `{ value, label }` options or API
 * options `{ id, label }` directly.
 *
 * - `searchable` turns it into a combobox with type-ahead filtering.
 * - `remote` (with searchable) skips local filtering and emits `search`
 *   (debounced) so the parent can query an `/options?search=` endpoint.
 * - `multiple` selects several values (model is an array).
 */
const props = withDefaults(
    defineProps<{
        options: readonly SelectOptionInput[];
        label?: string;
        placeholder?: string;
        error?: FieldError;
        hint?: string;
        required?: boolean;
        disabled?: boolean;
        id?: string;
        name?: string;
        searchable?: boolean;
        remote?: boolean;
        multiple?: boolean;
        clearable?: boolean;
        loading?: boolean;
        emptyText?: string;
        /** Label to show for the current value before its option is loaded (remote edit forms). */
        initialLabel?: string;
        searchDebounce?: number;
        hideLabel?: boolean;
        size?: 'sm' | 'md';
        class?: string;
    }>(),
    {
        placeholder: 'Select an option',
        emptyText: 'No options found',
        searchDebounce: 300,
        size: 'md',
    },
);

const model = defineModel<ModelValue>();

const emit = defineEmits<{
    /** Debounced search term (searchable + remote). */
    search: [term: string];
    /** The original option object for a single selection (null when cleared). */
    select: [option: SelectOptionInput | null];
}>();

const open = ref(false);
const searchTerm = ref('');
const normalized = computed<NormalizedOption[]>(() =>
    normalizeOptions(props.options),
);

/** Remember labels of values seen so the display survives remote option changes. */
const labelCache = reactive(new Map<Value, string>());
watch(
    normalized,
    (options) => {
        for (const option of options) {
            labelCache.set(option.value, option.label);
        }
    },
    { immediate: true },
);
watch(
    () => props.initialLabel,
    (initialLabel) => {
        const current = model.value;
        if (
            initialLabel &&
            current !== null &&
            current !== undefined &&
            !Array.isArray(current) &&
            !labelCache.has(current)
        ) {
            labelCache.set(current, initialLabel);
        }
    },
    { immediate: true },
);

const selectedValues = computed<Value[]>(() => {
    const value = model.value;
    if (value === null || value === undefined || value === '') {
        return [];
    }
    return Array.isArray(value) ? value : [value];
});

const hasValue = computed(() => selectedValues.value.length > 0);

function labelFor(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }
    return labelCache.get(value as Value) ?? String(value);
}

const displayText = computed(() => {
    if (!hasValue.value) {
        return props.placeholder;
    }
    if (props.multiple) {
        const labels = selectedValues.value.map(labelFor);
        return labels.length <= 2
            ? labels.join(', ')
            : `${labels.length} selected`;
    }
    return labelFor(selectedValues.value[0]);
});

const filtered = computed(() => {
    if (!props.searchable || props.remote) {
        return normalized.value;
    }
    const term = searchTerm.value.trim().toLowerCase();
    if (term === '') {
        return normalized.value;
    }
    return normalized.value.filter((option) =>
        option.label.toLowerCase().includes(term),
    );
});

function originalOption(value: Value): SelectOptionInput | null {
    return (
        props.options.find((option) => (option.value ?? option.id) === value) ??
        null
    );
}

function onUpdate(value: unknown): void {
    if (props.multiple) {
        model.value = Array.isArray(value) ? (value as Value[]) : [];
        return;
    }
    const next =
        value === null || value === undefined || value === ''
            ? null
            : (value as Value);
    model.value = next;
    emit('select', next === null ? null : originalOption(next));
}

function clear(): void {
    model.value = props.multiple ? [] : null;
    searchTerm.value = '';
    if (!props.multiple) {
        emit('select', null);
    }
}

function removeValue(value: Value): void {
    model.value = selectedValues.value.filter((item) => item !== value);
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(searchTerm, (term) => {
    if (!props.remote) {
        return;
    }
    clearTimeout(searchTimer);
    searchTimer = setTimeout(
        () => emit('search', term.trim()),
        props.searchDebounce,
    );
});
onBeforeUnmount(() => clearTimeout(searchTimer));

const triggerClasses = computed(
    () => (invalid: boolean) =>
        inputClasses(
            invalid,
            cn(
                'flex items-center justify-between gap-2 text-left data-[placeholder]:text-gray-400',
                props.size === 'sm' && 'h-9 px-3',
                props.clearable && hasValue.value ? 'pr-16' : 'pr-10',
            ),
        ),
);
</script>

<template>
    <FormField
        :id="id"
        v-slot="{ id: controlId, describedBy, invalid }"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :hide-label="hideLabel"
        :class="props.class"
    >
        <!-- Searchable: combobox with type-ahead -->
        <ComboboxRoot
            v-if="searchable"
            v-model:open="open"
            :model-value="
                multiple ? selectedValues : (selectedValues[0] ?? null)
            "
            :multiple="multiple"
            :disabled="disabled"
            :name="name"
            :required="required"
            ignore-filter
            open-on-click
            @update:model-value="onUpdate"
        >
            <ComboboxAnchor class="relative">
                <ComboboxInput
                    :id="controlId"
                    v-model="searchTerm"
                    :display-value="multiple ? undefined : labelFor"
                    :placeholder="
                        multiple && hasValue
                            ? `${selectedValues.length} selected — type to search`
                            : placeholder
                    "
                    autocomplete="off"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                    :aria-required="required ? 'true' : undefined"
                    :class="
                        inputClasses(
                            invalid,
                            cn(
                                size === 'sm' && 'h-9 px-3',
                                clearable && hasValue ? 'pr-16' : 'pr-10',
                            ),
                        )
                    "
                />
                <span
                    class="absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-0.5"
                >
                    <LoaderCircle
                        v-if="loading"
                        class="size-4 animate-spin text-gray-400"
                        aria-hidden="true"
                    />
                    <button
                        v-if="clearable && hasValue && !disabled"
                        type="button"
                        class="flex size-7 items-center justify-center rounded-md text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                        aria-label="Clear selection"
                        @click.stop="clear"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                    <ComboboxTrigger
                        class="flex size-7 items-center justify-center rounded-md text-gray-500 hover:text-gray-700 disabled:cursor-not-allowed dark:text-gray-400 dark:hover:text-gray-200"
                        aria-label="Show options"
                    >
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="open && 'rotate-180'"
                            aria-hidden="true"
                        />
                    </ComboboxTrigger>
                </span>
            </ComboboxAnchor>
            <ComboboxPortal>
                <ComboboxContent
                    position="popper"
                    :side-offset="6"
                    :class="
                        cn(
                            POPOVER_PANEL,
                            'w-(--reka-combobox-trigger-width) min-w-48 p-1',
                        )
                    "
                >
                    <ComboboxViewport
                        class="custom-scrollbar max-h-72 overflow-y-auto"
                    >
                        <div
                            v-if="loading && filtered.length === 0"
                            class="flex items-center gap-2 px-3 py-2.5 text-sm text-gray-500 dark:text-gray-400"
                        >
                            <LoaderCircle
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            Loading…
                        </div>
                        <div
                            v-else-if="filtered.length === 0"
                            class="px-3 py-2.5 text-sm text-gray-500 dark:text-gray-400"
                        >
                            {{ emptyText }}
                        </div>
                        <ComboboxItem
                            v-for="option in filtered"
                            :key="option.value"
                            :value="option.value"
                            :disabled="option.disabled"
                            :class="cn(MENU_ITEM, 'pr-9')"
                        >
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate">{{ option.label }}</span>
                                <span
                                    v-if="option.description"
                                    class="truncate text-theme-xs font-normal text-gray-500 dark:text-gray-400"
                                >
                                    {{ option.description }}
                                </span>
                            </span>
                            <ComboboxItemIndicator
                                class="absolute right-3 text-brand-500"
                            >
                                <Check class="size-4" aria-hidden="true" />
                            </ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxViewport>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>

        <!-- Plain select -->
        <SelectRoot
            v-else
            v-model:open="open"
            :model-value="
                multiple ? selectedValues : (selectedValues[0] ?? undefined)
            "
            :multiple="multiple"
            :disabled="disabled"
            :name="name"
            :required="required"
            @update:model-value="onUpdate"
        >
            <div class="relative">
                <SelectTrigger
                    :id="controlId"
                    :aria-invalid="invalid ? 'true' : undefined"
                    :aria-describedby="describedBy"
                    :class="triggerClasses(invalid)"
                >
                    <span
                        :class="
                            cn(
                                'truncate',
                                hasValue
                                    ? 'text-gray-800 dark:text-white/90'
                                    : 'text-gray-400 dark:text-white/30',
                            )
                        "
                    >
                        {{ displayText }}
                    </span>
                </SelectTrigger>
                <span
                    class="pointer-events-none absolute top-1/2 right-3 flex -translate-y-1/2 items-center gap-1 text-gray-500 dark:text-gray-400"
                >
                    <LoaderCircle
                        v-if="loading"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    <ChevronDown
                        class="size-4 transition-transform"
                        :class="open && 'rotate-180'"
                        aria-hidden="true"
                    />
                </span>
                <button
                    v-if="clearable && hasValue && !disabled"
                    type="button"
                    class="absolute top-1/2 right-8 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                    aria-label="Clear selection"
                    @click.stop="clear"
                >
                    <X class="size-4" aria-hidden="true" />
                </button>
            </div>
            <SelectPortal>
                <SelectContent
                    position="popper"
                    :side-offset="6"
                    :class="
                        cn(
                            POPOVER_PANEL,
                            'max-h-(--reka-select-content-available-height) w-(--reka-select-trigger-width) min-w-48 p-1',
                        )
                    "
                >
                    <SelectViewport class="custom-scrollbar max-h-72">
                        <div
                            v-if="normalized.length === 0"
                            class="px-3 py-2.5 text-sm text-gray-500 dark:text-gray-400"
                        >
                            {{ loading ? 'Loading…' : emptyText }}
                        </div>
                        <SelectItem
                            v-for="option in normalized"
                            :key="option.value"
                            :value="option.value"
                            :disabled="option.disabled"
                            :class="cn(MENU_ITEM, 'pr-9')"
                        >
                            <SelectItemText class="truncate">{{
                                option.label
                            }}</SelectItemText>
                            <SelectItemIndicator
                                class="absolute right-3 text-brand-500"
                            >
                                <Check class="size-4" aria-hidden="true" />
                            </SelectItemIndicator>
                        </SelectItem>
                    </SelectViewport>
                </SelectContent>
            </SelectPortal>
        </SelectRoot>

        <!-- Selected chips for searchable multi-select -->
        <div
            v-if="searchable && multiple && hasValue"
            class="mt-2 flex flex-wrap gap-1.5"
        >
            <span
                v-for="value in selectedValues"
                :key="value"
                class="inline-flex items-center gap-1 rounded-full bg-brand-50 py-1 pr-1 pl-2.5 text-theme-xs font-medium text-brand-600 dark:bg-brand-500/15 dark:text-brand-400"
            >
                {{ labelFor(value) }}
                <button
                    type="button"
                    class="flex size-4 items-center justify-center rounded-full hover:bg-brand-100 dark:hover:bg-brand-500/25"
                    :aria-label="`Remove ${labelFor(value)}`"
                    :disabled="disabled"
                    @click="removeValue(value)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </span>
        </div>
    </FormField>
</template>
