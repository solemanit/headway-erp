import type { Component } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { PermissionInput } from '@/stores/auth';
import type { StatusTone } from '@/utils/status';

export type { StatusTone };

export type ButtonVariant =
    | 'primary'
    | 'secondary'
    | 'outline'
    | 'danger'
    | 'ghost'
    | 'success';
export type ButtonSize = 'sm' | 'md' | 'lg';

/** Form components accept a single message or Laravel's message array. */
export type FieldError = string | string[] | null | undefined;

export function firstError(error: FieldError): string | undefined {
    if (Array.isArray(error)) {
        return error[0];
    }

    return error ?? undefined;
}

/** Options for FormSelect/FilterDropdown: `{ value, label }` or API options `{ id, label }`. */
export interface SelectOptionInput {
    value?: string | number;
    id?: string | number;
    label: string;
    description?: string;
    disabled?: boolean;
    [key: string]: unknown;
}

export interface NormalizedOption {
    value: string | number;
    label: string;
    description?: string;
    disabled?: boolean;
}

export function normalizeOptions(
    options: readonly SelectOptionInput[],
): NormalizedOption[] {
    return options
        .map((option) => ({
            value: (option.value ?? option.id) as string | number,
            label: option.label,
            description: option.description,
            disabled: option.disabled,
        }))
        .filter(
            (option) => option.value !== undefined && option.value !== null,
        );
}

export type Breakpoint = 'sm' | 'md' | 'lg' | 'xl';

export interface TableColumn {
    /** Row property (dot notation supported, e.g. "student.name"). */
    key: string;
    label: string;
    sortable?: boolean;
    /** API sort field when it differs from `key`. */
    sortKey?: string;
    align?: 'left' | 'center' | 'right';
    /** Classes for body cells. */
    class?: string;
    /** Classes for the header cell. */
    headerClass?: string;
    /** CSS width, e.g. "120px". */
    width?: string;
    /** Hide the column below this breakpoint. */
    hideBelow?: Breakpoint;
}

export interface TabItem {
    value: string;
    label: string;
    icon?: Component;
    /** Small counter/badge next to the label. */
    badge?: string | number;
    disabled?: boolean;
}

export interface DropdownItem {
    label: string;
    icon?: Component;
    to?: RouteLocationRaw;
    href?: string;
    onSelect?: () => void;
    variant?: 'default' | 'danger';
    disabled?: boolean;
    /** Hidden when the user lacks the permission (any of). */
    permission?: PermissionInput;
    /** Render a separator before this item. */
    separatorBefore?: boolean;
}

export interface DescriptionItem {
    /** Slot name suffix: `#item-{key}` replaces the value. */
    key?: string;
    label: string;
    value?: string | number | null;
    /** Column span in the grid. */
    span?: 1 | 2 | 'full';
}

export interface StatisticsTrend {
    /** e.g. 12.5 (percent) or "12.5%". */
    value: number | string;
    direction?: 'up' | 'down' | 'neutral';
    /** e.g. "vs last month". */
    label?: string;
    /** For metrics where down is good (expenses). */
    invert?: boolean;
}

export interface RejectedFile {
    file: File;
    /** Human readable reason (wrong type, too large, too many files). */
    reason: string;
}
