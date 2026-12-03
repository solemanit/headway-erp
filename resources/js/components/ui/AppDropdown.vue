<script setup lang="ts">
import { EllipsisVertical } from '@lucide/vue';
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from 'reka-ui';
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { cn } from '@/utils/cn';
import type { DropdownItem } from './types';
import {
    MENU_ITEM,
    MENU_ITEM_DANGER,
    POPOVER_PANEL,
    buttonClasses,
} from './variants';

/**
 * Menu of actions (row actions, export menus …).
 * <AppDropdown :items="[{ label: 'Edit', icon: Pencil, to: `/courses/${row.id}/edit`, permission: 'courses.edit' },
 *                       { label: 'Delete', icon: Trash, variant: 'danger', onSelect: () => remove(row) }]" />
 * Without a #trigger slot a "⋮" icon button labelled by `label` is rendered.
 */
const props = withDefaults(
    defineProps<{
        items?: readonly DropdownItem[];
        /** Accessible name of the default trigger. */
        label?: string;
        /** Optional heading inside the menu. */
        heading?: string;
        align?: 'start' | 'center' | 'end';
        disabled?: boolean;
        contentClass?: string;
    }>(),
    { items: () => [], label: 'Open actions menu', align: 'end' },
);

defineSlots<{
    trigger?(): unknown;
    default?(): unknown;
}>();

const auth = useAuthStore();
const router = useRouter();

const visibleItems = computed(() =>
    props.items.filter((item) => auth.can(item.permission)),
);

function onSelect(item: DropdownItem): void {
    if (item.disabled) {
        return;
    }
    if (item.to) {
        void router.push(item.to);
    } else if (item.href) {
        window.open(item.href, '_blank', 'noopener');
    }
    item.onSelect?.();
}
</script>

<template>
    <DropdownMenuRoot
        v-if="visibleItems.length > 0 || $slots.default"
        :modal="false"
    >
        <DropdownMenuTrigger
            v-if="$slots.trigger"
            as-child
            :disabled="disabled"
        >
            <slot name="trigger" />
        </DropdownMenuTrigger>
        <DropdownMenuTrigger
            v-else
            :disabled="disabled"
            :aria-label="label"
            :class="
                buttonClasses({
                    variant: 'ghost',
                    size: 'sm',
                    iconOnly: true,
                    class: 'data-[state=open]:bg-gray-100 dark:data-[state=open]:bg-white/5',
                })
            "
        >
            <EllipsisVertical aria-hidden="true" />
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent
                :align="align"
                :side-offset="6"
                :collision-padding="8"
                :class="cn(POPOVER_PANEL, 'min-w-48 p-1', contentClass)"
            >
                <DropdownMenuLabel
                    v-if="heading"
                    class="px-3 pt-2 pb-1 text-theme-xs font-medium tracking-wide text-gray-400 uppercase"
                >
                    {{ heading }}
                </DropdownMenuLabel>
                <template
                    v-for="(item, index) in visibleItems"
                    :key="`${item.label}-${index}`"
                >
                    <DropdownMenuSeparator
                        v-if="item.separatorBefore && index > 0"
                        class="my-1 h-px bg-gray-100 dark:bg-gray-800"
                    />
                    <DropdownMenuItem
                        :disabled="item.disabled"
                        :class="
                            cn(
                                MENU_ITEM,
                                item.variant === 'danger' && MENU_ITEM_DANGER,
                            )
                        "
                        @select="onSelect(item)"
                    >
                        <component
                            :is="item.icon"
                            v-if="item.icon"
                            aria-hidden="true"
                        />
                        {{ item.label }}
                    </DropdownMenuItem>
                </template>
                <slot />
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
