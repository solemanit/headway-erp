<script setup lang="ts">
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { cn } from '@/utils/cn';
import type { TabItem } from './types';

/**
 * Accessible tabs (arrow-key navigation via reka-ui).
 * <AppTabs v-model="tab" :tabs="[{ value: 'profile', label: 'Profile' }, …]" sync-query="tab">
 *   <template #profile>…</template>
 * </AppTabs>
 * Each tab's panel is the slot named after its value. `syncQuery` keeps the
 * active tab in the URL (?tab=…) so it survives reloads and can be linked.
 */
const props = withDefaults(
    defineProps<{
        tabs: readonly TabItem[];
        variant?: 'underline' | 'pills';
        /** Query-string key to sync the active tab with. */
        syncQuery?: string;
        /** Keep inactive panels mounted (preserves form state). */
        keepAlive?: boolean;
        class?: string;
        listClass?: string;
    }>(),
    { variant: 'underline' },
);

const model = defineModel<string>();
const route = useRoute();
const router = useRouter();

function isValid(value: unknown): value is string {
    return (
        typeof value === 'string' &&
        props.tabs.some((tab) => tab.value === value && !tab.disabled)
    );
}

const active = computed(() => {
    if (isValid(model.value)) {
        return model.value;
    }
    const fromQuery = props.syncQuery
        ? route.query[props.syncQuery]
        : undefined;
    if (isValid(fromQuery)) {
        return fromQuery;
    }
    return props.tabs.find((tab) => !tab.disabled)?.value ?? '';
});

// Initialise the model from the URL (or the first tab).
if (model.value !== active.value) {
    model.value = active.value;
}

watch(
    () => (props.syncQuery ? route.query[props.syncQuery] : undefined),
    (value) => {
        if (isValid(value) && value !== model.value) {
            model.value = value;
        }
    },
);

function select(value: string | number): void {
    const next = String(value);
    model.value = next;
    if (props.syncQuery && route.query[props.syncQuery] !== next) {
        void router.replace({
            query: { ...route.query, [props.syncQuery]: next },
        });
    }
}
</script>

<template>
    <TabsRoot
        :model-value="active"
        :class="props.class"
        :unmount-on-hide="!keepAlive"
        @update:model-value="select"
    >
        <TabsList
            :class="
                cn(
                    'flex custom-scrollbar max-w-full overflow-x-auto',
                    variant === 'underline'
                        ? 'gap-6 border-b border-gray-200 dark:border-gray-800'
                        : 'w-fit gap-1 rounded-xl bg-gray-100 p-1 dark:bg-gray-900',
                    listClass,
                )
            "
        >
            <TabsTrigger
                v-for="tab in tabs"
                :key="tab.value"
                :value="tab.value"
                :disabled="tab.disabled"
                :class="
                    cn(
                        'inline-flex shrink-0 items-center gap-2 text-sm font-medium whitespace-nowrap transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                        variant === 'underline'
                            ? '-mb-px border-b-2 border-transparent px-0.5 pt-1 pb-3 text-gray-500 hover:text-gray-700 data-[state=active]:border-brand-500 data-[state=active]:text-brand-500 dark:text-gray-400 dark:hover:text-gray-200 dark:data-[state=active]:text-brand-400'
                            : 'rounded-lg px-3 py-2 text-gray-500 hover:text-gray-700 data-[state=active]:bg-white data-[state=active]:text-gray-900 data-[state=active]:shadow-theme-xs dark:text-gray-400 dark:hover:text-gray-200 dark:data-[state=active]:bg-gray-800 dark:data-[state=active]:text-white',
                    )
                "
            >
                <component
                    :is="tab.icon"
                    v-if="tab.icon"
                    class="size-4"
                    aria-hidden="true"
                />
                {{ tab.label }}
                <span
                    v-if="
                        tab.badge !== undefined &&
                        tab.badge !== null &&
                        tab.badge !== ''
                    "
                    class="rounded-full bg-gray-100 px-2 py-0.5 text-theme-xs font-medium text-gray-600 dark:bg-white/5 dark:text-gray-300"
                >
                    {{ tab.badge }}
                </span>
            </TabsTrigger>
        </TabsList>
        <TabsContent
            v-for="tab in tabs"
            :key="tab.value"
            :value="tab.value"
            class="pt-6 outline-hidden"
        >
            <slot :name="tab.value" />
        </TabsContent>
    </TabsRoot>
</template>
