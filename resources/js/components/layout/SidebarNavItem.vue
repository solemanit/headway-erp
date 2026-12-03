<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, useId } from 'vue';
import { RouterLink } from 'vue-router';
import { isNavItemActive, type NavItem } from '@/config/navigation';
import { cn } from '@/utils/cn';

const props = defineProps<{
    item: NavItem;
    path: string;
    showLabels: boolean;
    open: boolean;
}>();

const emit = defineEmits<{ toggle: []; navigate: [] }>();

const panelId = `nav-group-${useId()}`;
const hasChildren = computed(() => (props.item.children?.length ?? 0) > 0);
const active = computed(() => isNavItemActive(props.item, props.path));
const expanded = computed(
    () => hasChildren.value && props.open && props.showLabels,
);
</script>

<template>
    <li>
        <template v-if="hasChildren">
            <button
                type="button"
                :class="
                    cn(
                        'group menu-item',
                        active ? 'menu-item-active' : 'menu-item-inactive',
                        !showLabels && 'xl:justify-center',
                    )
                "
                :aria-expanded="expanded ? 'true' : 'false'"
                :aria-controls="panelId"
                @click="emit('toggle')"
            >
                <component
                    :is="item.icon"
                    v-if="item.icon"
                    :class="
                        cn(
                            'size-6 shrink-0',
                            active
                                ? 'menu-item-icon-active'
                                : 'menu-item-icon-inactive',
                        )
                    "
                    :stroke-width="1.6"
                    aria-hidden="true"
                />
                <span :class="showLabels ? 'flex-1 truncate' : 'sr-only'">{{
                    item.label
                }}</span>
                <ChevronDown
                    v-if="showLabels"
                    :class="
                        cn(
                            'ml-auto size-5 shrink-0 transition-transform duration-200',
                            expanded
                                ? 'rotate-180 text-brand-500 dark:text-brand-400'
                                : 'text-gray-500 dark:text-gray-400',
                        )
                    "
                    aria-hidden="true"
                />
            </button>
            <div
                :id="panelId"
                class="grid transition-[grid-template-rows] duration-300 ease-in-out"
                :class="expanded ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                :inert="!expanded || undefined"
            >
                <ul
                    class="ml-9 space-y-1 overflow-hidden"
                    :class="expanded && 'mt-2'"
                >
                    <li
                        v-for="child in item.children"
                        :key="child.to ?? child.label"
                    >
                        <RouterLink
                            v-if="child.to"
                            :to="child.to"
                            :class="
                                cn(
                                    'menu-dropdown-item',
                                    isNavItemActive(child, path)
                                        ? 'menu-dropdown-item-active'
                                        : 'menu-dropdown-item-inactive',
                                )
                            "
                            :aria-current="
                                isNavItemActive(child, path)
                                    ? 'page'
                                    : undefined
                            "
                            @click="emit('navigate')"
                        >
                            {{ child.label }}
                        </RouterLink>
                    </li>
                </ul>
            </div>
        </template>

        <RouterLink
            v-else-if="item.to"
            :to="item.to"
            :class="
                cn(
                    'group menu-item',
                    active ? 'menu-item-active' : 'menu-item-inactive',
                    !showLabels && 'xl:justify-center',
                )
            "
            :aria-current="active ? 'page' : undefined"
            @click="emit('navigate')"
        >
            <component
                :is="item.icon"
                v-if="item.icon"
                :class="
                    cn(
                        'size-6 shrink-0',
                        active
                            ? 'menu-item-icon-active'
                            : 'menu-item-icon-inactive',
                    )
                "
                :stroke-width="1.6"
                aria-hidden="true"
            />
            <span :class="showLabels ? 'truncate' : 'sr-only'">{{
                item.label
            }}</span>
        </RouterLink>
    </li>
</template>
