<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { StudentMatch } from '@/types/students';
import { formatDate } from '@/utils/format';
import { MATCH_FIELD_LABELS } from './studentOptions';

/**
 * Possible duplicates (StudentMatchResource). Profile links open in a new
 * tab so the form being filled is not lost.
 */
withDefaults(
    defineProps<{
        matches: readonly StudentMatch[];
        compact?: boolean;
    }>(),
    { compact: false },
);
</script>

<template>
    <ul class="divide-y divide-gray-100 dark:divide-gray-800" role="list">
        <li
            v-for="match in matches"
            :key="match.id"
            :class="[
                'flex items-start gap-3',
                compact ? 'py-2 first:pt-0 last:pb-0' : 'py-3',
            ]"
        >
            <AppAvatar
                :src="match.photo_url"
                :name="match.name"
                :size="compact ? 'sm' : 'md'"
                decorative
            />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <RouterLink
                        :to="`/students/${match.id}`"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1 font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400"
                    >
                        {{ match.name }}
                        <ExternalLink class="size-3.5" aria-hidden="true" />
                        <span class="sr-only">(opens in a new tab)</span>
                    </RouterLink>
                    <span
                        class="font-mono text-theme-xs text-gray-500 dark:text-gray-400"
                        >{{ match.student_code }}</span
                    >
                    <StatusBadge
                        :status="match.status"
                        :label="match.status_label"
                    />
                </div>
                <p
                    class="mt-0.5 text-theme-xs break-words text-gray-500 dark:text-gray-400"
                >
                    {{ match.phone }}
                    <template v-if="match.email"> · {{ match.email }}</template>
                    <template v-if="match.father_name">
                        · Father: {{ match.father_name }}</template
                    >
                    · Registered {{ formatDate(match.registration_date) }}
                </p>
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    <span class="text-theme-xs text-gray-500 dark:text-gray-400"
                        >Same</span
                    >
                    <AppBadge
                        v-for="field in match.matched_on"
                        :key="field"
                        :tone="match.is_strong ? 'warning' : 'gray'"
                        >{{ MATCH_FIELD_LABELS[field] ?? field }}</AppBadge
                    >
                    <AppBadge v-if="match.is_strong" tone="error"
                        >Likely the same person</AppBadge
                    >
                </div>
            </div>
        </li>
    </ul>
</template>
