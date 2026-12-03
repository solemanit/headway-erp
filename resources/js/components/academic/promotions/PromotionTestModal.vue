<script setup lang="ts">
import { CircleCheck, CircleX, FlaskConical } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { validatePromotion } from '@/api/academic';
import { isApiError, type ValidationErrors } from '@/api/types';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppModal from '@/components/ui/AppModal.vue';
import FormDate from '@/components/ui/FormDate.vue';
import FormInput from '@/components/ui/FormInput.vue';
import { useMoney } from '@/composables/useMoney';
import type { PromotionValidation } from '@/types/academic';
import { formatDate, humanize } from '@/utils/format';
import { toId } from '../courses/courseForm';
import { academicErrorMessage } from '../errors';
import { loadCourseOptions } from '../optionLoaders';
import RemoteSelect from '../RemoteSelect.vue';
import { normalizePromotionCode } from './promotionForm';
import { formatDiscount, todayInAppTimezone } from './promotionState';

/**
 * "Test code" tool: checks a promotion code against a course on a given day
 * (GET /promotions/validate) and previews the discount the API would give.
 */
const props = withDefaults(
    defineProps<{
        /** Prefill the code (e.g. from a promotion row). */
        initialCode?: string;
    }>(),
    { initialCode: '' },
);

const open = defineModel<boolean>('open', { default: false });

const money = useMoney();

const fields = reactive<{
    code: string;
    course_id: string | number | null;
    date: string | null;
}>({ code: '', course_id: null, date: null });
const errors = ref<ValidationErrors>({});
const checking = ref(false);
const failure = ref<string | null>(null);
const result = ref<PromotionValidation | null>(null);
/** The inputs the shown result belongs to. */
const checked = ref<{ code: string; date: string | null } | null>(null);

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }
        fields.code = props.initialCode;
        fields.date = todayInAppTimezone();
        errors.value = {};
        failure.value = null;
        result.value = null;
        checked.value = null;
    },
    { immediate: true },
);

const code = computed({
    get: () => fields.code,
    set: (value: string | number | null | undefined) => {
        fields.code = String(value ?? '').toUpperCase();
        delete errors.value.code;
    },
});

function onCourseChange(value: string | number | null | undefined): void {
    fields.course_id = value ?? null;
    delete errors.value.course_id;
}

const courseFetcher = (search: string) =>
    loadCourseOptions(search, { markIneligible: true });

async function check(): Promise<void> {
    if (checking.value) {
        return;
    }
    const normalized = normalizePromotionCode(fields.code);
    const courseId = toId(fields.course_id);
    const local: ValidationErrors = {};
    if (normalized === '') {
        local.code = ['Enter a promotion code.'];
    }
    if (courseId === null) {
        local.course_id = ['Select a course.'];
    }
    errors.value = local;
    if (courseId === null || Object.keys(local).length > 0) {
        return;
    }

    checking.value = true;
    failure.value = null;
    try {
        const response = await validatePromotion({
            code: normalized,
            course_id: courseId,
            date: fields.date,
        });
        result.value = response.data;
        checked.value = { code: normalized, date: fields.date };
    } catch (error: unknown) {
        result.value = null;
        if (isApiError(error) && error.isValidation && error.errors) {
            errors.value = error.errors;
        } else {
            failure.value = academicErrorMessage(error);
        }
    } finally {
        checking.value = false;
    }
}

const discountLabel = computed(() => {
    const promotion = result.value?.promotion;
    return promotion ? formatDiscount(promotion, money.symbol.value) : null;
});
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Test a promotion code"
        description="Check whether a code applies to a course on a given day and preview the discount."
        size="lg"
    >
        <form
            id="promotion-test"
            class="space-y-5"
            novalidate
            @submit.prevent="check"
        >
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <FormInput
                    v-model="code"
                    label="Promotion code"
                    placeholder="e.g. WINTER10"
                    autocomplete="off"
                    :maxlength="30"
                    input-class="uppercase"
                    :error="errors.code"
                    required
                    autofocus
                />
                <FormDate
                    v-model="fields.date"
                    label="Date"
                    hint="Defaults to today."
                    :error="errors.date"
                />
            </div>
            <RemoteSelect
                :model-value="fields.course_id"
                :fetcher="courseFetcher"
                label="Course"
                placeholder="Select a course"
                :error="errors.course_id"
                required
                @update:model-value="onCourseChange"
            />
        </form>

        <div class="mt-6 space-y-4" aria-live="polite">
            <AppAlert v-if="failure" variant="error">{{ failure }}</AppAlert>

            <template v-if="result && checked">
                <AppAlert
                    v-if="result.valid"
                    variant="success"
                    :icon="CircleCheck"
                    :title="`${checked.code} can be applied`"
                >
                    <span v-if="result.promotion">
                        {{ result.promotion.name }} ·
                        {{ discountLabel }} off
                    </span>
                    <span v-if="checked.date">
                        on {{ formatDate(checked.date) }}</span
                    >.
                </AppAlert>
                <AppAlert
                    v-else
                    variant="warning"
                    :icon="CircleX"
                    :title="`${checked.code} cannot be applied`"
                >
                    {{ result.reason }}
                    <span
                        v-if="result.reason_code"
                        class="mt-1 block text-theme-xs opacity-80"
                        >Reason: {{ humanize(result.reason_code) }}</span
                    >
                </AppAlert>

                <dl
                    class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 p-4 sm:grid-cols-3 dark:border-gray-800"
                >
                    <div>
                        <dt class="text-theme-xs text-gray-500 dark:text-gray-400">
                            Regular fee
                        </dt>
                        <dd
                            class="mt-1 font-medium text-gray-800 dark:text-white/90"
                        >
                            {{ money.format(result.regular_fee) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-theme-xs text-gray-500 dark:text-gray-400">
                            Discount
                        </dt>
                        <dd
                            class="mt-1 font-medium text-success-600 dark:text-success-500"
                        >
                            {{
                                result.discount_amount === null
                                    ? '—'
                                    : `− ${money.format(result.discount_amount)}`
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-theme-xs text-gray-500 dark:text-gray-400">
                            Final fee
                        </dt>
                        <dd
                            class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90"
                        >
                            {{
                                result.final_fee === null
                                    ? money.format(result.regular_fee)
                                    : money.format(result.final_fee)
                            }}
                        </dd>
                    </div>
                </dl>
            </template>
        </div>

        <template #footer>
            <AppButton variant="outline" @click="open = false">Close</AppButton>
            <AppButton
                type="submit"
                form="promotion-test"
                :icon="FlaskConical"
                :loading="checking"
                >Check code</AppButton
            >
        </template>
    </AppModal>
</template>
