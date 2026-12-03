<script setup lang="ts">
import { computed } from 'vue';
import AppCard from '@/components/ui/AppCard.vue';
import DescriptionList from '@/components/ui/DescriptionList.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { DescriptionItem } from '@/components/ui/types';
import type { StudentProfile } from '@/types/students';
import { formatDate, formatDateTime } from '@/utils/format';

/** "Profile" tab: every field of the student, plus who created/updated it. */
const props = defineProps<{ student: StudentProfile }>();

const personal = computed<DescriptionItem[]>(() => [
    { label: 'Full name', value: props.student.name },
    { label: 'Student ID', value: props.student.student_code },
    { label: "Father's name", value: props.student.father_name },
    { label: "Mother's name", value: props.student.mother_name },
    { label: 'Gender', value: props.student.gender_label },
    {
        label: 'Date of birth',
        value: props.student.date_of_birth
            ? `${formatDate(props.student.date_of_birth)}${
                  props.student.age !== null
                      ? ` (${props.student.age} years)`
                      : ''
              }`
            : null,
    },
]);

const contact = computed<DescriptionItem[]>(() => [
    { key: 'phone', label: 'Phone', value: props.student.phone },
    {
        key: 'alt_phone',
        label: 'Alternative phone',
        value: props.student.alt_phone,
    },
    { key: 'email', label: 'Email', value: props.student.email, span: 2 },
]);

const addresses = computed<DescriptionItem[]>(() => [
    { label: 'Present address', value: props.student.present_address },
    { label: 'Permanent address', value: props.student.permanent_address },
]);

const emergency = computed<DescriptionItem[]>(() => [
    { label: 'Name', value: props.student.emergency_contact_name },
    {
        key: 'emergency_phone',
        label: 'Phone',
        value: props.student.emergency_contact_phone,
    },
    { label: 'Relation', value: props.student.emergency_contact_relation },
]);

const registration = computed<DescriptionItem[]>(() => [
    {
        label: 'Registration date',
        value: formatDate(props.student.registration_date),
    },
    { key: 'status', label: 'Status' },
    { label: 'Notes', value: props.student.notes, span: 'full' },
]);

const record = computed<DescriptionItem[]>(() => [
    { label: 'Created by', value: props.student.created_by?.name ?? null },
    { label: 'Created', value: formatDateTime(props.student.created_at) },
    { label: 'Last updated by', value: props.student.updated_by?.name ?? null },
    { label: 'Last updated', value: formatDateTime(props.student.updated_at) },
]);

function telHref(value: string | null): string | undefined {
    return value ? `tel:${value.replace(/[^0-9+]/g, '')}` : undefined;
}

const LINK =
    'text-brand-500 hover:text-brand-600 hover:underline dark:text-brand-400';
</script>

<template>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <AppCard title="Personal information">
                <DescriptionList :items="personal" :columns="2" />
            </AppCard>

            <AppCard title="Contact">
                <DescriptionList :items="contact" :columns="2">
                    <template #item-phone>
                        <a :href="telHref(student.phone)" :class="LINK">{{
                            student.phone
                        }}</a>
                    </template>
                    <template #item-alt_phone>
                        <a
                            v-if="student.alt_phone"
                            :href="telHref(student.alt_phone)"
                            :class="LINK"
                            >{{ student.alt_phone }}</a
                        >
                        <template v-else>—</template>
                    </template>
                    <template #item-email>
                        <a
                            v-if="student.email"
                            :href="`mailto:${student.email}`"
                            :class="LINK"
                            >{{ student.email }}</a
                        >
                        <template v-else>—</template>
                    </template>
                </DescriptionList>
            </AppCard>

            <AppCard title="Addresses">
                <DescriptionList
                    :items="addresses"
                    :columns="2"
                    class="[&_dd]:whitespace-pre-line"
                />
            </AppCard>
        </div>

        <div class="space-y-6">
            <AppCard title="Registration">
                <DescriptionList
                    :items="registration"
                    :columns="1"
                    class="[&_dd]:whitespace-pre-line"
                >
                    <template #item-status>
                        <StatusBadge
                            :status="student.status"
                            :label="student.status_label"
                        />
                    </template>
                </DescriptionList>
            </AppCard>

            <AppCard title="Emergency contact">
                <DescriptionList :items="emergency" :columns="1">
                    <template #item-emergency_phone>
                        <a
                            v-if="student.emergency_contact_phone"
                            :href="telHref(student.emergency_contact_phone)"
                            :class="LINK"
                            >{{ student.emergency_contact_phone }}</a
                        >
                        <template v-else>—</template>
                    </template>
                </DescriptionList>
            </AppCard>

            <AppCard title="Record">
                <DescriptionList :items="record" :columns="1" />
            </AppCard>
        </div>
    </div>
</template>
