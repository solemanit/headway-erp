<script setup lang="ts">
import { X } from '@lucide/vue';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
    VisuallyHidden,
} from 'reka-ui';
import { computed } from 'vue';
import { cn } from '@/utils/cn';

/**
 * Accessible modal dialog (focus trap, Escape, scroll lock via reka-ui).
 * <AppModal v-model:open="show" title="Edit category" size="md">
 *   …form…
 *   <template #footer><AppButton @click="show = false" variant="outline">Cancel</AppButton></template>
 * </AppModal>
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        size?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | 'full';
        /** Show the × button (default true). */
        closable?: boolean;
        /** Prevent closing by Escape/outside click (e.g. while saving). */
        persistent?: boolean;
        /** Visually hide the title (still announced). */
        hideHeader?: boolean;
        bodyClass?: string;
        class?: string;
    }>(),
    { size: 'md', closable: true },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ close: [] }>();

defineSlots<{
    default?(): unknown;
    footer?(): unknown;
    header?(): unknown;
}>();

const SIZES = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-2xl',
    xl: 'sm:max-w-4xl',
    '2xl': 'sm:max-w-6xl',
    full: 'sm:max-w-[calc(100vw-4rem)]',
} as const;

const sizeClass = computed(() => SIZES[props.size]);

function onOpenChange(value: boolean): void {
    if (!value && props.persistent) {
        return;
    }
    open.value = value;
    if (!value) {
        emit('close');
    }
}

function preventIfPersistent(event: Event): void {
    if (props.persistent) {
        event.preventDefault();
    }
}
</script>

<template>
    <DialogRoot :open="open" @update:open="onOpenChange">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-[99998] bg-gray-900/50 backdrop-blur-[2px] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                :class="
                    cn(
                        'fixed top-1/2 left-1/2 z-[99999] flex max-h-[calc(100dvh-2rem)] w-[calc(100vw-2rem)] -translate-x-1/2 -translate-y-1/2 flex-col rounded-2xl border border-gray-200 bg-white shadow-theme-xl outline-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 dark:border-gray-800 dark:bg-gray-900',
                        sizeClass,
                        props.class,
                    )
                "
                @escape-key-down="preventIfPersistent"
                @pointer-down-outside="preventIfPersistent"
                @interact-outside="preventIfPersistent"
            >
                <div
                    v-if="!hideHeader"
                    class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800"
                >
                    <div class="min-w-0">
                        <slot name="header">
                            <DialogTitle
                                class="text-lg font-semibold text-gray-800 dark:text-white/90"
                            >
                                {{ title }}
                            </DialogTitle>
                            <DialogDescription
                                v-if="description"
                                class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                            >
                                {{ description }}
                            </DialogDescription>
                        </slot>
                    </div>
                    <DialogClose
                        v-if="closable"
                        :disabled="persistent"
                        class="-mt-1 -mr-2 flex size-9 shrink-0 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 disabled:cursor-not-allowed disabled:opacity-50 dark:hover:bg-white/5 dark:hover:text-gray-200"
                        aria-label="Close"
                    >
                        <X class="size-5" aria-hidden="true" />
                    </DialogClose>
                </div>
                <VisuallyHidden v-else>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">{{
                        description
                    }}</DialogDescription>
                </VisuallyHidden>

                <div
                    :class="
                        cn(
                            'custom-scrollbar flex-1 overflow-y-auto px-5 py-5 sm:px-6',
                            bodyClass,
                        )
                    "
                >
                    <slot />
                </div>

                <div
                    v-if="$slots.footer"
                    class="flex flex-col-reverse gap-2 border-t border-gray-100 px-5 py-4 sm:flex-row sm:justify-end sm:px-6 dark:border-gray-800"
                >
                    <slot name="footer" />
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
