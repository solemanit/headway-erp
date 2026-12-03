<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { computed, useSlots, type Component } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import type { ButtonSize, ButtonVariant } from './types';
import { buttonClasses } from './variants';

/**
 * <AppButton variant="primary" :icon="Plus" :loading="form.processing" type="submit">Save</AppButton>
 * Renders a RouterLink when `to` is set, an <a> when `href` is set.
 */
const props = withDefaults(
    defineProps<{
        variant?: ButtonVariant;
        size?: ButtonSize;
        type?: 'button' | 'submit' | 'reset';
        loading?: boolean;
        disabled?: boolean;
        /** Leading icon component (lucide). */
        icon?: Component;
        /** Trailing icon component. */
        iconRight?: Component;
        to?: RouteLocationRaw;
        href?: string;
        /** Full width. */
        block?: boolean;
        /** Accessible label — required for icon-only buttons. */
        ariaLabel?: string;
        class?: string;
    }>(),
    {
        variant: 'primary',
        size: 'md',
        type: 'button',
    },
);

const slots = useSlots();
const iconOnly = computed(
    () => !slots.default && !!(props.icon || props.iconRight),
);
const inactive = computed(() => props.disabled || props.loading);

const classes = computed(() =>
    buttonClasses({
        variant: props.variant,
        size: props.size,
        iconOnly: iconOnly.value,
        block: props.block,
        class: props.class,
    }),
);

function blockWhenInactive(event: MouseEvent): void {
    if (inactive.value) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}
</script>

<template>
    <RouterLink
        v-if="to && !inactive"
        :to="to"
        :class="classes"
        :aria-label="ariaLabel"
    >
        <component :is="icon" v-if="icon" aria-hidden="true" />
        <slot />
        <component :is="iconRight" v-if="iconRight" aria-hidden="true" />
    </RouterLink>
    <a
        v-else-if="href || to"
        :href="inactive ? undefined : href"
        :class="classes"
        :aria-label="ariaLabel"
        :aria-disabled="inactive ? 'true' : undefined"
        :role="inactive ? 'link' : undefined"
        @click="blockWhenInactive"
    >
        <LoaderCircle v-if="loading" class="animate-spin" aria-hidden="true" />
        <component :is="icon" v-else-if="icon" aria-hidden="true" />
        <slot />
        <component :is="iconRight" v-if="iconRight" aria-hidden="true" />
    </a>
    <button
        v-else
        :type="type"
        :class="classes"
        :disabled="disabled || loading"
        :aria-busy="loading ? 'true' : undefined"
        :aria-label="ariaLabel"
    >
        <LoaderCircle v-if="loading" class="animate-spin" aria-hidden="true" />
        <component :is="icon" v-else-if="icon" aria-hidden="true" />
        <slot />
        <component
            :is="iconRight"
            v-if="iconRight && !(loading && iconOnly)"
            aria-hidden="true"
        />
    </button>
</template>
