<script setup lang="ts">
import { CalendarDays, ChevronDown, X } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, useId, watch } from 'vue';
import { cn } from '@/utils/cn';
import {
    DATE_RANGE_PRESET_LABELS,
    DEFAULT_DATE_RANGE_PRESETS,
    matchDateRangePreset,
    resolveDateRangePreset,
    type DateRange,
    type DateRangePreset,
} from '@/utils/dateRange';
import { formatDate } from '@/utils/format';
import AppButton from './AppButton.vue';
import FormDate from './FormDate.vue';
import { firstError, type FieldError } from './types';
import { POPOVER_PANEL } from './variants';

/**
 * <DateRangePicker v-model="range" label="Period" />  where range = { from: '2026-12-01', to: '2026-12-31' }
 * Presets include "This fiscal year" (fiscal year starts in July by default).
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        placeholder?: string;
        presets?: DateRangePreset[];
        /** First month of the fiscal year (1–12). */
        fiscalYearStartMonth?: number;
        /** 0 = Sunday … 6 = Saturday. */
        weekStartsOn?: number;
        min?: string;
        max?: string;
        error?: FieldError;
        clearable?: boolean;
        disabled?: boolean;
        hideLabel?: boolean;
        align?: 'start' | 'end';
        class?: string;
    }>(),
    {
        placeholder: 'Any date',
        presets: () => DEFAULT_DATE_RANGE_PRESETS,
        fiscalYearStartMonth: 7,
        weekStartsOn: 6,
        clearable: true,
        align: 'start',
    },
);

const model = defineModel<DateRange>({
    default: () => ({ from: null, to: null }),
});
const emit = defineEmits<{ change: [range: DateRange] }>();

const open = ref(false);
const draft = ref<DateRange>({ from: null, to: null });
const draftError = ref<string | null>(null);
const triggerId = `daterange-${useId()}`;

const presetOptions = computed(() => ({
    fiscalYearStartMonth: props.fiscalYearStartMonth,
    weekStartsOn: props.weekStartsOn,
}));

watch(open, (isOpen) => {
    if (isOpen) {
        draft.value = {
            from: model.value?.from ?? null,
            to: model.value?.to ?? null,
        };
        draftError.value = null;
    }
});

const activePreset = computed(() =>
    matchDateRangePreset(
        { from: model.value?.from ?? null, to: model.value?.to ?? null },
        props.presets,
        presetOptions.value,
    ),
);

const draftPreset = computed(() =>
    matchDateRangePreset(draft.value, props.presets, presetOptions.value),
);

const summary = computed(() => {
    const from = model.value?.from ?? null;
    const to = model.value?.to ?? null;
    if (!from && !to) {
        return props.placeholder;
    }
    const preset = activePreset.value;
    const dates =
        from && to
            ? from === to
                ? formatDate(from)
                : `${formatDate(from)} – ${formatDate(to)}`
            : from
              ? `From ${formatDate(from)}`
              : `Until ${formatDate(to)}`;
    return preset ? `${DATE_RANGE_PRESET_LABELS[preset]} (${dates})` : dates;
});

const hasValue = computed(() => !!(model.value?.from || model.value?.to));

function commit(range: DateRange): void {
    model.value = { from: range.from, to: range.to };
    emit('change', model.value);
}

function choosePreset(preset: DateRangePreset): void {
    const range = resolveDateRangePreset(preset, presetOptions.value);
    draft.value = range;
    commit(range);
    open.value = false;
}

function apply(): void {
    const { from, to } = draft.value;
    if (from && to && from > to) {
        draftError.value = 'The start date must be on or before the end date.';
        return;
    }
    commit(draft.value);
    open.value = false;
}

function clear(): void {
    commit({ from: null, to: null });
    open.value = false;
}

const message = computed(() => firstError(props.error));
</script>

<template>
    <div :class="cn('w-full sm:w-auto', props.class)">
        <label
            v-if="label"
            :for="triggerId"
            :class="
                cn(
                    'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400',
                    hideLabel && 'sr-only',
                )
            "
        >
            {{ label }}
        </label>
        <PopoverRoot v-model:open="open">
            <div class="relative">
                <PopoverTrigger
                    :id="triggerId"
                    :disabled="disabled"
                    :aria-invalid="message ? 'true' : undefined"
                    :class="
                        cn(
                            'flex h-11 w-full items-center gap-2 rounded-lg border border-gray-300 bg-white pr-10 pl-3.5 text-left text-sm shadow-theme-xs transition-colors hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-60 data-[state=open]:border-brand-300 sm:min-w-64 dark:border-gray-700 dark:bg-gray-900 dark:hover:bg-white/5',
                            message && 'border-error-300 dark:border-error-700',
                        )
                    "
                >
                    <CalendarDays
                        class="size-4 shrink-0 text-gray-500 dark:text-gray-400"
                        aria-hidden="true"
                    />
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
                        {{ summary }}
                    </span>
                    <ChevronDown
                        v-if="!(clearable && hasValue)"
                        class="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400"
                        aria-hidden="true"
                    />
                </PopoverTrigger>
                <button
                    v-if="clearable && hasValue && !disabled"
                    type="button"
                    class="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                    aria-label="Clear date range"
                    @click="clear"
                >
                    <X class="size-4" aria-hidden="true" />
                </button>
            </div>
            <PopoverPortal>
                <PopoverContent
                    :align="align"
                    :side-offset="6"
                    :collision-padding="12"
                    :class="
                        cn(POPOVER_PANEL, 'w-[min(calc(100vw-2rem),34rem)] p-0')
                    "
                >
                    <div class="flex flex-col sm:flex-row">
                        <div
                            class="flex gap-1 overflow-x-auto border-b border-gray-100 p-2 sm:w-44 sm:flex-col sm:overflow-visible sm:border-r sm:border-b-0 dark:border-gray-800"
                            role="group"
                            aria-label="Quick ranges"
                        >
                            <button
                                v-for="preset in presets"
                                :key="preset"
                                type="button"
                                :aria-pressed="
                                    draftPreset === preset ? 'true' : 'false'
                                "
                                :class="
                                    cn(
                                        'shrink-0 rounded-lg px-3 py-2 text-left text-sm whitespace-nowrap transition-colors',
                                        draftPreset === preset
                                            ? 'bg-brand-50 font-medium text-brand-600 dark:bg-brand-500/15 dark:text-brand-400'
                                            : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5',
                                    )
                                "
                                @click="choosePreset(preset)"
                            >
                                {{ DATE_RANGE_PRESET_LABELS[preset] }}
                            </button>
                        </div>
                        <div class="flex flex-1 flex-col gap-4 p-4">
                            <p
                                class="text-sm font-medium text-gray-800 dark:text-white/90"
                            >
                                Custom range
                            </p>
                            <div
                                class="grid grid-cols-1 gap-3 2xsm:grid-cols-2"
                            >
                                <FormDate
                                    v-model="draft.from"
                                    label="From"
                                    :min="min"
                                    :max="draft.to ?? max"
                                    size="sm"
                                />
                                <FormDate
                                    v-model="draft.to"
                                    label="To"
                                    :min="draft.from ?? min"
                                    :max="max"
                                    size="sm"
                                />
                            </div>
                            <p
                                v-if="draftError"
                                class="text-theme-xs text-error-500"
                                role="alert"
                            >
                                {{ draftError }}
                            </p>
                            <div class="mt-auto flex justify-end gap-2">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    @click="open = false"
                                    >Cancel</AppButton
                                >
                                <AppButton size="sm" @click="apply"
                                    >Apply</AppButton
                                >
                            </div>
                        </div>
                    </div>
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
        <p
            v-if="message"
            class="mt-1.5 text-theme-xs text-error-500"
            role="alert"
        >
            {{ message }}
        </p>
    </div>
</template>
