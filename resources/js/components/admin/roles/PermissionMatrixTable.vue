<script setup lang="ts">
import { computed } from 'vue';
import FormCheckbox from '@/components/ui/FormCheckbox.vue';
import type {
    PermissionAction,
    PermissionGroup,
    PermissionMatrix,
    PermissionModule,
} from '@/types/admin';
import { cn } from '@/utils/cn';
import {
    columnPermissionNames,
    groupPermissionNames,
    matrixPermissionNames,
    modulePermissionNames,
    type UsePermissionMatrix,
} from './permissionMatrix';

/**
 * Module × action permission grid with select-all per row, column and group.
 * The header row and the module column are sticky; the grid scrolls inside
 * its own container (horizontally on small screens).
 */
const props = withDefaults(
    defineProps<{
        matrix: PermissionMatrix;
        /** Groups to show (already filtered by the module search). */
        groups: readonly PermissionGroup[];
        state: UsePermissionMatrix;
        /** No editing controls (no roles.manage, protected role…). */
        readonly?: boolean;
        /** Super Admin: every permission shown as granted. */
        allGranted?: boolean;
        roleName?: string;
    }>(),
    { readonly: false, allGranted: false, roleName: '' },
);

interface MatrixCell {
    action: PermissionAction;
    name: string | null;
}

interface MatrixRow {
    module: PermissionModule;
    cells: MatrixCell[];
    names: string[];
}

interface MatrixSection {
    group: PermissionGroup;
    rows: MatrixRow[];
    names: string[];
}

const actions = computed(() => props.matrix.actions);

const sections = computed<MatrixSection[]>(() =>
    props.groups.map((group) => ({
        group,
        names: groupPermissionNames(group, actions.value),
        rows: group.modules.map((module) => ({
            module,
            names: modulePermissionNames(module, actions.value),
            cells: actions.value.map((action) => ({
                action,
                name: module.permissions[action.key] ?? null,
            })),
        })),
    })),
);

const columns = computed(() => {
    const modules = props.groups.flatMap((group) => group.modules);
    return actions.value.map((action) => ({
        action,
        names: columnPermissionNames(modules, action.key),
    }));
});

const visibleNames = computed(() =>
    matrixPermissionNames(props.matrix, props.groups),
);

const LOCKED_HINT =
    'You do not hold this permission yourself, so you cannot grant it.';

function isGranted(name: string): boolean {
    return props.allGranted || props.state.has(name);
}

function bulkChecked(names: readonly string[]): boolean {
    if (props.allGranted) {
        return names.length > 0;
    }
    return props.state.stateOf(names) === 'all';
}

function bulkIndeterminate(names: readonly string[]): boolean {
    return !props.allGranted && props.state.stateOf(names) === 'some';
}

function bulkDisabled(names: readonly string[]): boolean {
    return (
        props.readonly ||
        props.allGranted ||
        // Also true for an empty list (nothing to toggle).
        names.every((name) => props.state.isLocked(name))
    );
}

function grantedCount(names: readonly string[]): number {
    return props.allGranted ? names.length : props.state.count(names);
}

function toggleBulk(names: readonly string[]): void {
    if (!props.readonly && !props.allGranted) {
        props.state.toggleMany(names);
    }
}

function toggleCell(cell: MatrixCell, checked: boolean): void {
    if (cell.name && !props.readonly && !props.allGranted) {
        props.state.toggle(cell.name, checked);
    }
}

function cellDisabled(name: string): boolean {
    return (
        props.readonly ||
        props.allGranted ||
        (props.state.isLocked(name) && !props.state.has(name))
    );
}

function cellClasses(name: string | null): string {
    const base =
        'border-b border-gray-100 px-2 py-3 text-center transition-colors dark:border-gray-800';
    if (name && !props.allGranted && props.state.isChanged(name)) {
        return cn(
            base,
            props.state.has(name)
                ? 'bg-success-50 dark:bg-success-500/10'
                : 'bg-error-50 dark:bg-error-500/10',
        );
    }
    return cn(
        base,
        'group-hover/row:bg-gray-50 dark:group-hover/row:bg-white/[0.02]',
    );
}

function cellTitle(name: string): string | undefined {
    if (props.readonly || props.allGranted) {
        return undefined;
    }
    if (props.state.isLocked(name) && !props.state.has(name)) {
        return LOCKED_HINT;
    }
    if (props.state.isChanged(name)) {
        return props.state.has(name)
            ? 'Will be granted when you save'
            : 'Will be revoked when you save';
    }
    return undefined;
}

const HEAD_CELL =
    'sticky top-0 z-20 border-b border-gray-200 bg-gray-50 px-2 py-3 dark:border-gray-800 dark:bg-gray-800';
</script>

<template>
    <div
        class="custom-scrollbar max-h-[calc(100dvh-14rem)] min-h-64 overflow-auto"
        role="region"
        :aria-label="`Permission matrix${roleName ? ` for ${roleName}` : ''}`"
        tabindex="0"
        data-focus-ring="inset"
    >
        <table
            class="w-full min-w-[60rem] border-separate border-spacing-0 text-sm"
        >
            <caption class="sr-only">
                Permissions
                {{ roleName ? `of the ${roleName} role` : '' }}
                by module and action
            </caption>
            <thead>
                <tr>
                    <th
                        scope="col"
                        :class="
                            cn(
                                HEAD_CELL,
                                'left-0 z-30 w-64 min-w-56 px-4 text-left sm:px-5',
                            )
                        "
                    >
                        <div class="flex items-center gap-3">
                            <FormCheckbox
                                :model-value="bulkChecked(visibleNames)"
                                :indeterminate="bulkIndeterminate(visibleNames)"
                                :disabled="bulkDisabled(visibleNames)"
                                aria-label="Every permission shown"
                                @update:model-value="toggleBulk(visibleNames)"
                            />
                            <span
                                class="text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400"
                                >Module</span
                            >
                        </div>
                    </th>
                    <th
                        v-for="column in columns"
                        :key="column.action.key"
                        scope="col"
                        :class="cn(HEAD_CELL, 'min-w-20 text-center')"
                    >
                        <div class="flex flex-col items-center gap-2">
                            <span
                                class="text-theme-xs font-medium text-gray-500 uppercase dark:text-gray-400"
                                >{{ column.action.label }}</span
                            >
                            <FormCheckbox
                                :model-value="bulkChecked(column.names)"
                                :indeterminate="bulkIndeterminate(column.names)"
                                :disabled="bulkDisabled(column.names)"
                                :aria-label="`${column.action.label} on every module shown`"
                                :data-column="column.action.key"
                                @update:model-value="toggleBulk(column.names)"
                            />
                        </div>
                    </th>
                    <th
                        scope="col"
                        :class="
                            cn(
                                HEAD_CELL,
                                'min-w-20 px-4 text-right text-theme-xs font-medium text-gray-500 uppercase sm:px-5 dark:text-gray-400',
                            )
                        "
                    >
                        Granted
                    </th>
                </tr>
            </thead>

            <tbody v-for="section in sections" :key="section.group.name">
                <tr>
                    <th
                        scope="rowgroup"
                        :colspan="actions.length + 2"
                        class="border-b border-gray-100 bg-gray-50/70 px-4 py-2.5 text-left sm:px-5 dark:border-gray-800 dark:bg-white/[0.03]"
                    >
                        <div
                            class="sticky left-4 inline-flex items-center gap-3 sm:left-5"
                        >
                            <FormCheckbox
                                :model-value="bulkChecked(section.names)"
                                :indeterminate="
                                    bulkIndeterminate(section.names)
                                "
                                :disabled="bulkDisabled(section.names)"
                                :aria-label="`Every ${section.group.name} permission`"
                                :data-group="section.group.name"
                                @update:model-value="toggleBulk(section.names)"
                            />
                            <span
                                class="text-sm font-semibold text-gray-800 dark:text-white/90"
                                >{{ section.group.name }}</span
                            >
                            <span
                                class="rounded-full bg-white px-2 py-0.5 text-theme-xs font-medium text-gray-600 tabular-nums ring-1 ring-gray-200 dark:bg-gray-900 dark:text-gray-300 dark:ring-gray-700"
                            >
                                {{ grantedCount(section.names) }} /
                                {{ section.names.length }}
                            </span>
                        </div>
                    </th>
                </tr>
                <tr
                    v-for="row in section.rows"
                    :key="row.module.key"
                    class="group/row"
                >
                    <th
                        scope="row"
                        class="sticky left-0 z-10 border-b border-gray-100 bg-white px-4 py-3 text-left font-normal group-hover/row:bg-gray-50 sm:px-5 dark:border-gray-800 dark:bg-gray-900 dark:group-hover/row:bg-gray-800"
                    >
                        <div class="flex items-center gap-3">
                            <FormCheckbox
                                :model-value="bulkChecked(row.names)"
                                :indeterminate="bulkIndeterminate(row.names)"
                                :disabled="bulkDisabled(row.names)"
                                :aria-label="`Every ${row.module.label} permission`"
                                :data-module="row.module.key"
                                @update:model-value="toggleBulk(row.names)"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block truncate font-medium text-gray-800 dark:text-white/90"
                                    >{{ row.module.label }}</span
                                >
                                <span
                                    class="block font-mono text-[11px] text-gray-400 dark:text-gray-500"
                                    >{{ row.module.key }}</span
                                >
                            </span>
                        </div>
                    </th>
                    <td
                        v-for="cell in row.cells"
                        :key="cell.action.key"
                        :class="cellClasses(cell.name)"
                    >
                        <FormCheckbox
                            v-if="cell.name"
                            class="items-center"
                            :model-value="isGranted(cell.name)"
                            :disabled="cellDisabled(cell.name)"
                            :title="cellTitle(cell.name)"
                            :aria-label="`${row.module.label}: ${cell.action.label}`"
                            :data-permission="cell.name"
                            @update:model-value="
                                (checked: boolean) => toggleCell(cell, checked)
                            "
                        />
                        <span
                            v-else
                            class="text-gray-300 dark:text-gray-700"
                            aria-hidden="true"
                            >—</span
                        >
                    </td>
                    <td
                        class="border-b border-gray-100 px-4 py-3 text-right text-theme-xs whitespace-nowrap text-gray-500 tabular-nums group-hover/row:bg-gray-50 sm:px-5 dark:border-gray-800 dark:text-gray-400 dark:group-hover/row:bg-white/[0.02]"
                    >
                        {{ grantedCount(row.names) }} / {{ row.names.length }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
