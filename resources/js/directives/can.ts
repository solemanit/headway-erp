import type { Directive, DirectiveBinding } from 'vue';
import { useAuthStore, type PermissionInput } from '@/stores/auth';

/**
 * v-can="'courses.create'" or v-can="['invoices.approve', 'payments.approve']" (any of).
 *
 * The element is replaced by a comment placeholder when the user lacks the
 * permission and restored if the permission is granted later. Prefer
 * `v-if="$can(...)"` inside keyed v-for lists, where Vue may move elements.
 * UI hiding is never the only check — the API enforces permissions too.
 */
const placeholders = new WeakMap<HTMLElement, Comment>();

function permitted(binding: DirectiveBinding<PermissionInput>): boolean {
    return useAuthStore().can(binding.value);
}

function hide(el: HTMLElement): void {
    if (placeholders.has(el) || !el.parentNode) {
        return;
    }
    const placeholder = document.createComment(' v-can ');
    placeholders.set(el, placeholder);
    el.parentNode.replaceChild(placeholder, el);
}

function show(el: HTMLElement): void {
    const placeholder = placeholders.get(el);
    if (!placeholder) {
        return;
    }
    placeholder.parentNode?.replaceChild(el, placeholder);
    placeholders.delete(el);
}

function sync(
    el: HTMLElement,
    binding: DirectiveBinding<PermissionInput>,
): void {
    if (permitted(binding)) {
        show(el);
    } else {
        hide(el);
    }
}

export const vCan: Directive<HTMLElement, PermissionInput> = {
    mounted: sync,
    updated: sync,
    beforeUnmount(el) {
        // Put the element back so Vue can remove it from the DOM normally.
        show(el);
    },
};

export default vCan;
