<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppTooltip from '@/components/ui/AppTooltip.vue';
import { cn } from '@/utils/cn';
import { SUPER_ADMIN_ROLE } from './userActions';

/** Role names as badges; extra roles collapse into "+N" with a tooltip. */
const props = withDefaults(
    defineProps<{
        roles: readonly string[];
        /** Badges shown before collapsing into "+N". */
        max?: number;
        class?: string;
    }>(),
    { max: 3 },
);

/** Super Admin first, then alphabetical. */
const sorted = computed(() =>
    [...props.roles].sort((a, b) => {
        if (a === SUPER_ADMIN_ROLE) return -1;
        if (b === SUPER_ADMIN_ROLE) return 1;
        return a.localeCompare(b);
    }),
);
const visible = computed(() => sorted.value.slice(0, props.max));
const hidden = computed(() => sorted.value.slice(props.max));
</script>

<template>
    <div
        v-if="roles.length > 0"
        :class="cn('flex flex-wrap items-center gap-1.5', props.class)"
    >
        <AppBadge
            v-for="role in visible"
            :key="role"
            :tone="role === SUPER_ADMIN_ROLE ? 'brand' : 'gray'"
            :icon="role === SUPER_ADMIN_ROLE ? ShieldCheck : undefined"
        >
            {{ role }}
        </AppBadge>
        <AppTooltip v-if="hidden.length > 0" :content="hidden.join(', ')">
            <button
                type="button"
                class="rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500"
                :aria-label="`${hidden.length} more roles: ${hidden.join(', ')}`"
            >
                <AppBadge tone="gray">+{{ hidden.length }}</AppBadge>
            </button>
        </AppTooltip>
    </div>
    <span
        v-else
        :class="
            cn('text-theme-xs text-gray-400 dark:text-gray-500', props.class)
        "
        >No role</span
    >
</template>
