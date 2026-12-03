import { computed, shallowRef, type ComputedRef, type ShallowRef } from 'vue';
import type {
    PermissionAction,
    PermissionGroup,
    PermissionMatrix,
    PermissionModule,
} from '@/types/admin';

/**
 * Pure helpers + a small composable holding the role editor's permission
 * selection (GET /permissions matrix × the role's permission names).
 */

export type SelectionState = 'all' | 'some' | 'none';

export interface PermissionDiff {
    added: string[];
    removed: string[];
}

/** A module's permission names in the matrix's action order. */
export function modulePermissionNames(
    module: PermissionModule,
    actions: readonly PermissionAction[],
): string[] {
    return actions
        .map((action) => module.permissions[action.key])
        .filter((name): name is string => typeof name === 'string');
}

/** One action column across the given modules. */
export function columnPermissionNames(
    modules: readonly PermissionModule[],
    actionKey: string,
): string[] {
    return modules
        .map((module) => module.permissions[actionKey])
        .filter((name): name is string => typeof name === 'string');
}

export function groupPermissionNames(
    group: PermissionGroup,
    actions: readonly PermissionAction[],
): string[] {
    return group.modules.flatMap((module) =>
        modulePermissionNames(module, actions),
    );
}

export function matrixPermissionNames(
    matrix: PermissionMatrix,
    groups: readonly PermissionGroup[] = matrix.groups,
): string[] {
    return groups.flatMap((group) =>
        groupPermissionNames(group, matrix.actions),
    );
}

/**
 * Module search: a module matches on its label or key; a group whose name
 * matches keeps all of its modules. Groups without matches are dropped.
 */
export function filterPermissionGroups(
    groups: readonly PermissionGroup[],
    term: string,
): PermissionGroup[] {
    const needle = term.trim().toLowerCase();
    if (needle === '') {
        return [...groups];
    }

    return groups
        .map((group) => {
            if (group.name.toLowerCase().includes(needle)) {
                return group;
            }
            const modules = group.modules.filter(
                (module) =>
                    module.label.toLowerCase().includes(needle) ||
                    module.key
                        .toLowerCase()
                        .replace(/_/g, ' ')
                        .includes(needle) ||
                    module.key.toLowerCase().includes(needle),
            );
            return { ...group, modules };
        })
        .filter((group) => group.modules.length > 0);
}

export function selectionState(
    selected: ReadonlySet<string>,
    names: readonly string[],
): SelectionState {
    if (names.length === 0) {
        return 'none';
    }
    const count = names.filter((name) => selected.has(name)).length;
    if (count === 0) {
        return 'none';
    }

    return count === names.length ? 'all' : 'some';
}

export function countSelected(
    selected: ReadonlySet<string>,
    names: readonly string[],
): number {
    return names.filter((name) => selected.has(name)).length;
}

/** New set with `names` granted (value=true) or revoked, skipping locked ones. */
export function setPermissions(
    selected: ReadonlySet<string>,
    names: readonly string[],
    value: boolean,
    isLocked: (name: string) => boolean = () => false,
): Set<string> {
    const next = new Set(selected);
    for (const name of names) {
        if (isLocked(name)) {
            continue;
        }
        if (value) {
            next.add(name);
        } else {
            next.delete(name);
        }
    }

    return next;
}

export function diffPermissions(
    original: Iterable<string>,
    current: ReadonlySet<string>,
): PermissionDiff {
    const before = new Set(original);
    const added = [...current].filter((name) => !before.has(name)).sort();
    const removed = [...before].filter((name) => !current.has(name)).sort();

    return { added, removed };
}

/** PUT /roles/{id}/permissions body: the full, sorted permission list. */
export function permissionsPayload(current: ReadonlySet<string>): {
    permissions: string[];
} {
    return { permissions: [...current].sort() };
}

export interface UsePermissionMatrixOptions {
    /** Permissions the current user may not grant (privilege escalation guard). */
    isLocked?: (name: string) => boolean;
}

export interface UsePermissionMatrix {
    original: ShallowRef<Set<string>>;
    selected: ShallowRef<Set<string>>;
    diff: ComputedRef<PermissionDiff>;
    isDirty: ComputedRef<boolean>;
    payload: ComputedRef<{ permissions: string[] }>;
    /** Start (or restart after saving) from the role's permission names. */
    load: (names: Iterable<string>) => void;
    has: (name: string) => boolean;
    isChanged: (name: string) => boolean;
    isLocked: (name: string) => boolean;
    toggle: (name: string, value?: boolean) => void;
    setMany: (names: readonly string[], value: boolean) => void;
    /** Row/column/group "select all": grant every editable name, or revoke them all when already granted. */
    toggleMany: (names: readonly string[]) => void;
    stateOf: (names: readonly string[]) => SelectionState;
    count: (names: readonly string[]) => number;
    reset: () => void;
}

export function usePermissionMatrix(
    options: UsePermissionMatrixOptions = {},
): UsePermissionMatrix {
    const isLocked = options.isLocked ?? (() => false);
    const original = shallowRef<Set<string>>(new Set());
    const selected = shallowRef<Set<string>>(new Set());

    const diff = computed(() =>
        diffPermissions(original.value, selected.value),
    );
    const isDirty = computed(
        () => diff.value.added.length > 0 || diff.value.removed.length > 0,
    );
    const payload = computed(() => permissionsPayload(selected.value));

    function load(names: Iterable<string>): void {
        original.value = new Set(names);
        selected.value = new Set(original.value);
    }

    function has(name: string): boolean {
        return selected.value.has(name);
    }

    function isChanged(name: string): boolean {
        return original.value.has(name) !== selected.value.has(name);
    }

    function toggle(name: string, value?: boolean): void {
        if (isLocked(name)) {
            return;
        }
        const next = value ?? !selected.value.has(name);
        selected.value = setPermissions(selected.value, [name], next);
    }

    function setMany(names: readonly string[], value: boolean): void {
        selected.value = setPermissions(selected.value, names, value, isLocked);
    }

    function toggleMany(names: readonly string[]): void {
        const editable = names.filter((name) => !isLocked(name));
        if (editable.length === 0) {
            return;
        }
        const allGranted = editable.every((name) => selected.value.has(name));
        setMany(editable, !allGranted);
    }

    function stateOf(names: readonly string[]): SelectionState {
        return selectionState(selected.value, names);
    }

    function count(names: readonly string[]): number {
        return countSelected(selected.value, names);
    }

    function reset(): void {
        selected.value = new Set(original.value);
    }

    return {
        original,
        selected,
        diff,
        isDirty,
        payload,
        load,
        has,
        isChanged,
        isLocked,
        toggle,
        setMany,
        toggleMany,
        stateOf,
        count,
        reset,
    };
}
