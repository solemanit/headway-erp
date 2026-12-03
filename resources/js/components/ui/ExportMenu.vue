<script setup lang="ts">
import { Download, FileSpreadsheet, FileText } from '@lucide/vue';
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuTrigger,
} from 'reka-ui';
import { ref } from 'vue';
import { isApiError } from '@/api/types';
import { useToast } from '@/composables/useToast';
import { useAuthStore, type PermissionInput } from '@/stores/auth';
import { cn } from '@/utils/cn';
import { downloadFile } from '@/utils/download';
import { MENU_ITEM, POPOVER_PANEL, buttonClasses } from './variants';

type ExportFormat = 'xlsx' | 'pdf';

/**
 * Export button for list pages (§4 exports: GET …/export?format=xlsx|pdf&<filters>).
 * <ExportMenu url="/courses/export" :params="exportParams" permission="courses.export" filename="courses" />
 */
const props = withDefaults(
    defineProps<{
        /** API path relative to /api/v1. */
        url: string;
        /** Current list filters (same shape as list params; page/per_page are dropped). */
        params?: Record<string, unknown>;
        formats?: ExportFormat[];
        permission?: PermissionInput;
        /** File name (without extension) when the server sends none. */
        filename?: string;
        label?: string;
    }>(),
    {
        params: () => ({}),
        formats: () => ['xlsx', 'pdf'],
        filename: 'export',
        label: 'Export',
    },
);

const auth = useAuthStore();
const toast = useToast();
const busy = ref<ExportFormat | null>(null);

const LABELS: Record<ExportFormat, string> = {
    xlsx: 'Excel (.xlsx)',
    pdf: 'PDF document',
};
const ICONS = { xlsx: FileSpreadsheet, pdf: FileText } as const;

async function run(format: ExportFormat): Promise<void> {
    if (busy.value) {
        return;
    }
    busy.value = format;
    const { page: _page, per_page: _perPage, ...filters } = props.params;
    try {
        await downloadFile(
            props.url,
            { ...filters, format },
            `${props.filename}.${format}`,
        );
    } catch (error: unknown) {
        // 403/5xx/network are already announced by the HTTP layer.
        if (
            isApiError(error) &&
            error.status >= 400 &&
            error.status < 500 &&
            error.status !== 403 &&
            error.status !== 429
        ) {
            toast.error(error.message);
        }
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <DropdownMenuRoot v-if="auth.can(permission)" :modal="false">
        <DropdownMenuTrigger
            :disabled="busy !== null"
            :aria-busy="busy !== null ? 'true' : undefined"
            :class="buttonClasses({ variant: 'outline' })"
        >
            <Download :class="busy ? 'animate-pulse' : ''" aria-hidden="true" />
            {{ busy ? 'Exporting…' : label }}
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent
                align="end"
                :side-offset="6"
                :class="cn(POPOVER_PANEL, 'min-w-48 p-1')"
            >
                <DropdownMenuItem
                    v-for="format in formats"
                    :key="format"
                    :class="MENU_ITEM"
                    @select="run(format)"
                >
                    <component :is="ICONS[format]" aria-hidden="true" />
                    {{ LABELS[format] }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
