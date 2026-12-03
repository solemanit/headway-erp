<script setup lang="ts">
import { Plus, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import { createPromotion, updatePromotion } from '@/api/academic';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppDrawer from '@/components/ui/AppDrawer.vue';
import DateRangePicker from '@/components/ui/DateRangePicker.vue';
import FormInput from '@/components/ui/FormInput.vue';
import FormMoney from '@/components/ui/FormMoney.vue';
import FormSelect from '@/components/ui/FormSelect.vue';
import FormSwitch from '@/components/ui/FormSwitch.vue';
import FormTextarea from '@/components/ui/FormTextarea.vue';
import { useForm } from '@/composables/useForm';
import { useMoney } from '@/composables/useMoney';
import type { DiscountType, Promotion } from '@/types/academic';
import type { DateRange } from '@/utils/dateRange';
import { pluralize } from '@/utils/format';
import { loadCourseOptions } from '../optionLoaders';
import RemoteSelect from '../RemoteSelect.vue';
import {
    buildPromotionPayload,
    DISCOUNT_TYPE_OPTIONS,
    emptyPromotionForm,
    promotionToForm,
    validityError,
} from './promotionForm';
import { trimDecimal } from './promotionState';

/**
 * Create or edit a promotion code. The discount input switches between a
 * percentage (≤ 100) and a money amount with the discount type; leaving the
 * course empty makes the code valid for every discount-eligible course.
 */
const props = withDefaults(
    defineProps<{
        /** null = create a new promotion. */
        promotion?: Promotion | null;
    }>(),
    { promotion: null },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [promotion: Promotion] }>();

const money = useMoney();

const isEdit = computed(() => props.promotion !== null);
const formId = computed(() =>
    props.promotion
        ? `promotion-edit-${props.promotion.id}`
        : 'promotion-create',
);
const usedCount = computed(() => props.promotion?.used_count ?? 0);

const form = useForm(emptyPromotionForm());

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        const values = props.promotion
            ? promotionToForm(props.promotion)
            : emptyPromotionForm();
        Object.assign(form.data, values);
        form.setDefaults();
        form.clearErrors();
    },
    { immediate: true },
);

/** Codes are upper case (the API upper-cases them too). */
const code = computed({
    get: () => form.data.code,
    set: (value: string | number | null | undefined) => {
        form.data.code = String(value ?? '').toUpperCase();
    },
});

const discountType = computed({
    get: () => form.data.discount_type,
    set: (value: string | number | (string | number)[] | null | undefined) => {
        if (value === 'fixed' || value === 'percentage') {
            form.data.discount_type = value satisfies DiscountType;
        }
    },
});

/** Percentage input (number) ↔ decimal string in the form data. */
const percentValue = computed({
    get: () => {
        const value = form.data.discount_value;
        if (value === null || value === '') {
            return null;
        }
        const number = Number(value);
        return Number.isFinite(number) ? number : null;
    },
    set: (value: string | number | null | undefined) => {
        form.data.discount_value =
            value === null || value === undefined || value === ''
                ? null
                : String(value);
    },
});

const validity = computed({
    get: () => form.data.validity,
    set: (value: DateRange) => {
        form.data.validity = { from: value.from, to: value.to };
        form.clearErrors('starts_at', 'ends_at');
    },
});

const maxUses = computed({
    get: () => form.data.max_uses,
    set: (value: string | number | null | undefined) => {
        const number =
            value === null || value === undefined || value === ''
                ? null
                : Number(value);
        form.data.max_uses =
            number === null || !Number.isFinite(number) ? null : number;
    },
});

function onCourseChange(value: string | number | null | undefined): void {
    form.data.course_id = value ?? null;
}

const discountPreview = computed(() => {
    const value = form.data.discount_value;
    if (value === null || value === '' || !Number.isFinite(Number(value))) {
        return null;
    }
    const amount =
        form.data.discount_type === 'percentage'
            ? `${trimDecimal(value)}%`
            : money.format(value);
    const target =
        form.data.course_id === null || form.data.course_id === ''
            ? 'every discount-eligible course'
            : 'the selected course';
    return `${amount} off the regular fee of ${target}.`;
});

const maxUsesHint = computed(() =>
    usedCount.value > 0
        ? `Already used ${pluralize(usedCount.value, 'time')} — the limit cannot be lower than that. Leave empty for unlimited.`
        : 'Leave empty for unlimited uses.',
);

const courseFetcher = (search: string) =>
    loadCourseOptions(search, {
        disableIneligible: true,
        allowId: props.promotion?.course_id ?? null,
    });

const courseLabel = computed(() => {
    const course = props.promotion?.course;
    return course ? `${course.code} · ${course.name}` : undefined;
});

async function save(): Promise<void> {
    if (form.processing) {
        return;
    }
    const promotion = props.promotion;
    const result = await form.submit((data) => {
        const payload = buildPromotionPayload(data);
        return promotion
            ? updatePromotion(promotion.id, payload)
            : createPromotion(payload);
    });

    if (result) {
        emit('saved', result.data);
        open.value = false;
    }
}
</script>

<template>
    <AppDrawer
        v-model:open="open"
        :title="isEdit ? 'Edit promotion' : 'New promotion'"
        :description="
            isEdit
                ? 'Changes apply to future enrollments; discounts already given are not changed.'
                : 'Create a promotion code that admissions can apply to enrollments.'
        "
        size="lg"
        :persistent="form.processing"
    >
        <form :id="formId" class="space-y-5" novalidate @submit.prevent="save">
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <FormInput
                    v-model="code"
                    label="Code"
                    placeholder="e.g. WINTER10"
                    autocomplete="off"
                    :maxlength="30"
                    :error="form.errors.code"
                    hint="Letters, digits, hyphens and underscores."
                    input-class="uppercase"
                    required
                    autofocus
                />
                <FormInput
                    v-model="form.data.name"
                    label="Name"
                    placeholder="e.g. Winter Offer"
                    autocomplete="off"
                    :maxlength="150"
                    :error="form.errors.name"
                    required
                />
            </div>

            <FormTextarea
                v-model="form.data.description"
                label="Description"
                placeholder="Internal notes or terms of the offer"
                :rows="3"
                :maxlength="2000"
                :error="form.errors.description"
            />

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <FormSelect
                    v-model="discountType"
                    label="Discount type"
                    :options="DISCOUNT_TYPE_OPTIONS"
                    :error="form.errors.discount_type"
                    required
                />
                <FormInput
                    v-if="form.data.discount_type === 'percentage'"
                    v-model="percentValue"
                    type="number"
                    label="Discount"
                    placeholder="e.g. 15"
                    inputmode="decimal"
                    :min="0.01"
                    :max="100"
                    :step="0.01"
                    :error="form.errors.discount_value"
                    required
                >
                    <template #suffix>%</template>
                </FormInput>
                <FormMoney
                    v-else
                    v-model="form.data.discount_value"
                    label="Discount amount"
                    placeholder="0.00"
                    :error="form.errors.discount_value"
                    required
                />
            </div>

            <RemoteSelect
                :model-value="form.data.course_id"
                :fetcher="courseFetcher"
                label="Course"
                placeholder="All eligible courses"
                :initial-label="courseLabel"
                :error="form.errors.course_id"
                hint="Leave empty to apply the code to every discount-eligible course."
                @update:model-value="onCourseChange"
            />

            <DateRangePicker
                v-model="validity"
                label="Valid between"
                placeholder="No time limit"
                :error="validityError(form.errors)"
            />

            <FormInput
                v-model="maxUses"
                type="number"
                label="Maximum uses"
                placeholder="Unlimited"
                inputmode="numeric"
                :min="Math.max(1, usedCount)"
                :step="1"
                :error="form.errors.max_uses"
                :hint="maxUsesHint"
            />

            <FormSwitch
                v-model="form.data.is_active"
                label="Active"
                description="Switch off to stop the code from being applied without deleting it."
                :error="form.errors.is_active"
            />

            <AppAlert v-if="discountPreview" variant="info">
                {{ discountPreview }} The discount never exceeds the course
                fee.
            </AppAlert>
        </form>

        <template #footer>
            <AppButton
                variant="outline"
                :disabled="form.processing"
                @click="open = false"
                >Cancel</AppButton
            >
            <AppButton
                type="submit"
                :form="formId"
                :icon="isEdit ? Save : Plus"
                :loading="form.processing"
                :disabled="isEdit && !form.isDirty"
            >
                {{ isEdit ? 'Save changes' : 'Create promotion' }}
            </AppButton>
        </template>
    </AppDrawer>
</template>
