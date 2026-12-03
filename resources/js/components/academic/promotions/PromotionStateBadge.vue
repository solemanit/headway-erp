<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { Promotion } from '@/types/academic';
import {
    PROMOTION_STATE_HINTS,
    PROMOTION_STATE_LABELS,
    PROMOTION_STATE_TONES,
    promotionState,
} from './promotionState';

/** Active / Scheduled / Expired / Exhausted / Inactive badge for a promotion. */
const props = defineProps<{
    promotion: Pick<
        Promotion,
        | 'is_active'
        | 'starts_at'
        | 'ends_at'
        | 'max_uses'
        | 'used_count'
        | 'status'
    >;
}>();

const state = computed(() => promotionState(props.promotion));
</script>

<template>
    <span :title="PROMOTION_STATE_HINTS[state]">
        <StatusBadge
            :status="state"
            :label="PROMOTION_STATE_LABELS[state]"
            :tone="PROMOTION_STATE_TONES[state]"
        />
    </span>
</template>
