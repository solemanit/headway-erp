import { describe, expect, it } from 'vite-plus/test';
import type { PermissionMatrix } from '@/types/admin';
import {
    columnPermissionNames,
    diffPermissions,
    filterPermissionGroups,
    groupPermissionNames,
    matrixPermissionNames,
    modulePermissionNames,
    permissionsPayload,
    selectionState,
    setPermissions,
    usePermissionMatrix,
} from '../permissionMatrix';

/** Same shape as GET /permissions (RoleService::permissionMatrix()). */
const matrix: PermissionMatrix = {
    actions: [
        { key: 'view', label: 'View' },
        { key: 'create', label: 'Create' },
        { key: 'edit', label: 'Edit' },
        { key: 'delete', label: 'Delete' },
        { key: 'approve', label: 'Approve' },
        { key: 'print', label: 'Print' },
        { key: 'export', label: 'Export' },
        { key: 'manage', label: 'Manage' },
    ],
    groups: [
        {
            name: 'Academic',
            modules: [
                {
                    key: 'courses',
                    label: 'Courses',
                    permissions: {
                        view: 'courses.view',
                        create: 'courses.create',
                        edit: 'courses.edit',
                        delete: 'courses.delete',
                        export: 'courses.export',
                    },
                },
                {
                    key: 'course_documents',
                    label: 'Course Documents',
                    permissions: {
                        view: 'course_documents.view',
                        create: 'course_documents.create',
                        delete: 'course_documents.delete',
                    },
                },
            ],
        },
        {
            name: 'Finance',
            modules: [
                {
                    key: 'invoices',
                    label: 'Invoices',
                    permissions: {
                        view: 'invoices.view',
                        create: 'invoices.create',
                        print: 'invoices.print',
                        export: 'invoices.export',
                    },
                },
            ],
        },
    ],
};

const [academic, finance] = matrix.groups;
const courses = academic!.modules[0]!;

describe('permission matrix helpers', () => {
    it('lists a module row in action order and skips missing actions', () => {
        expect(modulePermissionNames(courses, matrix.actions)).toEqual([
            'courses.view',
            'courses.create',
            'courses.edit',
            'courses.delete',
            'courses.export',
        ]);
    });

    it('lists an action column across modules', () => {
        expect(columnPermissionNames(academic!.modules, 'delete')).toEqual([
            'courses.delete',
            'course_documents.delete',
        ]);
        expect(columnPermissionNames(academic!.modules, 'approve')).toEqual([]);
    });

    it('lists every permission of a group and of the matrix', () => {
        expect(groupPermissionNames(finance!, matrix.actions)).toEqual([
            'invoices.view',
            'invoices.create',
            'invoices.print',
            'invoices.export',
        ]);
        expect(matrixPermissionNames(matrix)).toHaveLength(12);
    });

    it('filters modules by label or key and keeps whole groups matching by name', () => {
        expect(
            filterPermissionGroups(matrix.groups, 'document').map((group) => [
                group.name,
                group.modules.map((module) => module.key),
            ]),
        ).toEqual([['Academic', ['course_documents']]]);

        expect(
            filterPermissionGroups(matrix.groups, 'finance')[0]?.modules,
        ).toHaveLength(1);
        expect(filterPermissionGroups(matrix.groups, '  ')).toHaveLength(2);
        expect(filterPermissionGroups(matrix.groups, 'payroll')).toEqual([]);
    });

    it('reports all / some / none selection states', () => {
        const selected = new Set(['courses.view', 'courses.create']);
        expect(
            selectionState(selected, ['courses.view', 'courses.create']),
        ).toBe('all');
        expect(selectionState(selected, ['courses.view', 'courses.edit'])).toBe(
            'some',
        );
        expect(selectionState(selected, ['invoices.view'])).toBe('none');
        expect(selectionState(selected, [])).toBe('none');
    });

    it('grants and revokes without touching locked permissions', () => {
        const locked = (name: string): boolean => name === 'courses.delete';
        const granted = setPermissions(
            new Set<string>(),
            ['courses.view', 'courses.delete'],
            true,
            locked,
        );
        expect([...granted]).toEqual(['courses.view']);

        const revoked = setPermissions(
            new Set(['courses.view', 'courses.delete']),
            ['courses.view', 'courses.delete'],
            false,
            locked,
        );
        expect([...revoked]).toEqual(['courses.delete']);
    });

    it('diffs the selection and builds a sorted PUT payload', () => {
        const current = new Set(['invoices.view', 'courses.view']);
        expect(
            diffPermissions(['courses.view', 'courses.edit'], current),
        ).toEqual({ added: ['invoices.view'], removed: ['courses.edit'] });
        expect(permissionsPayload(current)).toEqual({
            permissions: ['courses.view', 'invoices.view'],
        });
    });
});

describe('usePermissionMatrix', () => {
    it('toggles a single cell and tracks the dirty diff', () => {
        const state = usePermissionMatrix();
        state.load(['courses.view']);
        expect(state.isDirty.value).toBe(false);

        state.toggle('courses.create');
        expect(state.has('courses.create')).toBe(true);
        expect(state.isChanged('courses.create')).toBe(true);
        expect(state.isDirty.value).toBe(true);

        state.toggle('courses.create');
        expect(state.isDirty.value).toBe(false);
    });

    it('selects and clears a whole row', () => {
        const state = usePermissionMatrix();
        state.load(['courses.view']);
        const row = modulePermissionNames(courses, matrix.actions);

        expect(state.stateOf(row)).toBe('some');
        state.toggleMany(row);
        expect(state.stateOf(row)).toBe('all');
        expect(state.count(row)).toBe(5);
        expect(state.diff.value.added).toEqual([
            'courses.create',
            'courses.delete',
            'courses.edit',
            'courses.export',
        ]);

        state.toggleMany(row);
        expect(state.stateOf(row)).toBe('none');
        expect(state.diff.value).toEqual({
            added: [],
            removed: ['courses.view'],
        });
    });

    it('toggles a column across modules', () => {
        const state = usePermissionMatrix();
        state.load([]);
        const column = columnPermissionNames(
            matrix.groups.flatMap((group) => group.modules),
            'view',
        );

        state.toggleMany(column);
        expect(state.payload.value.permissions).toEqual([
            'course_documents.view',
            'courses.view',
            'invoices.view',
        ]);
    });

    it('toggles a whole group, leaving locked permissions alone', () => {
        const state = usePermissionMatrix({
            isLocked: (name) => name === 'invoices.print',
        });
        state.load(['courses.view']);
        const group = groupPermissionNames(finance!, matrix.actions);

        state.toggleMany(group);
        expect(state.payload.value.permissions).toEqual([
            'courses.view',
            'invoices.create',
            'invoices.export',
            'invoices.view',
        ]);
        // Every editable cell is granted, so the next toggle revokes them.
        state.toggleMany(group);
        expect(state.payload.value.permissions).toEqual(['courses.view']);

        state.toggle('invoices.print');
        expect(state.has('invoices.print')).toBe(false);
    });

    it('produces the full payload from the dirty diff and resets to the loaded state', () => {
        const state = usePermissionMatrix();
        state.load(['courses.view', 'courses.edit']);
        state.toggle('courses.edit', false);
        state.setMany(['invoices.view', 'invoices.export'], true);

        expect(state.diff.value).toEqual({
            added: ['invoices.export', 'invoices.view'],
            removed: ['courses.edit'],
        });
        expect(state.payload.value).toEqual({
            permissions: ['courses.view', 'invoices.export', 'invoices.view'],
        });

        state.reset();
        expect(state.isDirty.value).toBe(false);
        expect(state.payload.value.permissions).toEqual([
            'courses.edit',
            'courses.view',
        ]);
    });

    it('treats a reload after saving as the new baseline', () => {
        const state = usePermissionMatrix();
        state.load(['courses.view']);
        state.toggle('courses.edit');
        state.load(state.payload.value.permissions);

        expect(state.isDirty.value).toBe(false);
        expect(state.has('courses.edit')).toBe(true);
    });
});
