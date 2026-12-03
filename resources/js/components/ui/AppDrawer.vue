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
} from 'reka-ui';
import { computed } from 'vue';
import { cn } from '@/utils/cn';

/**
 * Slide-over panel for small forms (categories, departments, designations).
 * <AppDrawer v-model:open="drawer" title="New department" :persistent="form.processing">
 *   <form id="department-form" @submit.prevent="save">…</form>
 *   <template #footer>
 *     <AppButton variant="outline" @click="drawer = false">Cancel</AppButton>
 *     <AppButton type="submit" form="department-form" :loading="form.processing">Save</AppButton>
 *   </template>
 * </AppDrawer>
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        side?: 'right' | 'left';
        size?: 'sm' | 'md' | 'lg' | 'xl';
        closable?: boolean;
        persistent?: boolean;
        bodyClass?: string;
        class?: string;
    }>(),
    { side: 'right', size: 'md', closable: true },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ close: [] }>();

defineSlots<{
    default?(): unknown;
    footer?(): unknown;
}>();

const SIZES = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-md',
    lg: 'sm:max-w-xl',
    xl: 'sm:max-w-3xl',
} as const;

const positionClass = computed(() =>
    props.side === 'right'
        ? 'right-0 border-l data-[state=open]:slide-in-from-right data-[state=closed]:slide-out-to-right'
        : 'left-0 border-r data-[state=open]:slide-in-from-left data-[state=closed]:slide-out-to-left',
);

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
                        'fixed inset-y-0 z-[99999] flex h-dvh w-full flex-col border-gray-200 bg-white shadow-theme-xl outline-hidden duration-300 data-[state=closed]:animate-out data-[state=open]:animate-in dark:border-gray-800 dark:bg-gray-900',
                        SIZES[size],
                        positionClass,
                        props.class,
                    )
                "
                @escape-key-down="preventIfPersistent"
                @pointer-down-outside="preventIfPersistent"
                @interact-outside="preventIfPersistent"
            >
                <div
                    class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800"
                >
                    <div class="min-w-0">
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
