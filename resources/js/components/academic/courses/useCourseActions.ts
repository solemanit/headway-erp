import {
    Archive,
    CircleCheck,
    CirclePause,
    Copy,
    Eye,
    Pencil,
    Trash,
} from '@lucide/vue';
import type { Component } from 'vue';
import { useRouter } from 'vue-router';
import {
    activateCourse,
    archiveCourse,
    deactivateCourse,
    deleteCourse,
    duplicateCourse,
} from '@/api/academic';
import type { ApiResponse } from '@/api/types';
import type { DropdownItem } from '@/components/ui/types';
import { useConfirm, type ConfirmVariant } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { useAuthStore } from '@/stores/auth';
import type { Course } from '@/types/academic';
import { availableStatusActions, type CourseStatusAction } from './courseStatus';

interface StatusActionCopy {
    label: string;
    title: string;
    message: (course: Course) => string;
    confirmText: string;
    variant: ConfirmVariant;
    icon: Component;
    request: (id: number) => Promise<ApiResponse<Course>>;
    fallbackMessage: string;
}

const STATUS_ACTIONS: Record<CourseStatusAction, StatusActionCopy> = {
    activate: {
        label: 'Activate',
        title: 'Activate course?',
        message: (course) =>
            `${course.code} · ${course.name} will be offered for new enrollments, batches and promotions.`,
        confirmText: 'Activate',
        variant: 'success',
        icon: CircleCheck,
        request: activateCourse,
        fallbackMessage: 'Course activated.',
    },
    deactivate: {
        label: 'Deactivate',
        title: 'Deactivate course?',
        message: (course) =>
            `${course.code} · ${course.name} will no longer be offered in course pickers for new enrollments, batches or promotions. Existing records are not changed and you can activate it again later.`,
        confirmText: 'Deactivate',
        variant: 'warning',
        icon: CirclePause,
        request: deactivateCourse,
        fallbackMessage: 'Course deactivated.',
    },
    archive: {
        label: 'Archive',
        title: 'Archive course?',
        message: (course) =>
            `${course.code} · ${course.name} will be archived and hidden from course pickers. Its history is kept and it can be activated again later.`,
        confirmText: 'Archive',
        variant: 'warning',
        icon: Archive,
        request: archiveCourse,
        fallbackMessage: 'Course archived.',
    },
};

export interface CourseMenuOptions {
    /** Include "View details" (lists). */
    view?: boolean;
    /** Include "Edit" (lists; detail pages show a separate button). */
    edit?: boolean;
    /** Called with the updated course after a status change. */
    onChanged?: (course: Course) => void;
    /** Called after the course was deleted. */
    onDeleted?: (course: Course) => void;
}

export interface CourseActions {
    canEdit: (course: Course) => boolean;
    canDelete: (course: Course) => boolean;
    canDuplicate: (course: Course) => boolean;
    statusActions: (course: Course) => CourseStatusAction[];
    duplicate: (course: Course) => Promise<void>;
    changeStatus: (
        course: Course,
        action: CourseStatusAction,
        onChanged?: (course: Course) => void,
    ) => Promise<void>;
    remove: (course: Course, onDeleted?: (course: Course) => void) => Promise<void>;
    menuItems: (course: Course, options?: CourseMenuOptions) => DropdownItem[];
}

/**
 * Course row/header actions shared by the list and the detail page. Each
 * state-changing action is confirmed first; API failures (e.g. 409
 * course_has_enrollments) stay inside the dialog with the API's message.
 */
export function useCourseActions(): CourseActions {
    const router = useRouter();
    const toast = useToast();
    const auth = useAuthStore();
    const { confirm } = useConfirm();

    const canEdit = (course: Course): boolean =>
        course.can?.edit ?? auth.can('courses.edit');
    const canDelete = (course: Course): boolean =>
        course.can?.delete ?? auth.can('courses.delete');
    const canDuplicate = (course: Course): boolean =>
        course.can?.duplicate ?? auth.can('courses.create');
    const statusActions = (course: Course): CourseStatusAction[] =>
        availableStatusActions(course, auth.can('courses.edit'));

    async function duplicate(course: Course): Promise<void> {
        const outcome: { copy: Course | null; message: string | null } = {
            copy: null,
            message: null,
        };
        const confirmed = await confirm({
            title: 'Duplicate course?',
            message: `A new draft copy of ${course.code} · ${course.name} will be created with its modules (documents and batches are not copied). You will then be taken to the copy to review its code and details.`,
            confirmText: 'Duplicate',
            variant: 'primary',
            icon: Copy,
            onConfirm: async () => {
                const response = await duplicateCourse(course.id);
                outcome.copy = response.data;
                outcome.message = response.message;
            },
        });
        if (confirmed && outcome.copy) {
            toast.success(outcome.message ?? 'Course duplicated.');
            await router.push({
                name: 'courses.edit',
                params: { id: outcome.copy.id },
            });
        }
    }

    async function changeStatus(
        course: Course,
        action: CourseStatusAction,
        onChanged?: (course: Course) => void,
    ): Promise<void> {
        const copy = STATUS_ACTIONS[action];
        const outcome: { course: Course | null; message: string | null } = {
            course: null,
            message: null,
        };
        const confirmed = await confirm({
            title: copy.title,
            message: copy.message(course),
            confirmText: copy.confirmText,
            variant: copy.variant,
            icon: copy.icon,
            onConfirm: async () => {
                const response = await copy.request(course.id);
                outcome.course = response.data;
                outcome.message = response.message;
            },
        });
        if (confirmed && outcome.course) {
            toast.success(outcome.message ?? copy.fallbackMessage);
            onChanged?.(outcome.course);
        }
    }

    async function remove(
        course: Course,
        onDeleted?: (course: Course) => void,
    ): Promise<void> {
        const outcome: { message: string | null } = { message: null };
        const confirmed = await confirm({
            title: 'Delete course?',
            message: `${course.code} · ${course.name} will be removed from the course list. Courses with enrollments or batches cannot be deleted — archive them instead.`,
            confirmText: 'Delete course',
            variant: 'danger',
            icon: Trash,
            onConfirm: async () => {
                const response = await deleteCourse(course.id);
                outcome.message = response.message;
            },
        });
        if (confirmed) {
            toast.success(outcome.message ?? 'Course deleted.');
            onDeleted?.(course);
        }
    }

    function menuItems(
        course: Course,
        options: CourseMenuOptions = {},
    ): DropdownItem[] {
        const items: DropdownItem[] = [];
        if (options.view) {
            items.push({
                label: 'View details',
                icon: Eye,
                to: { name: 'courses.show', params: { id: course.id } },
            });
        }
        if (options.edit && canEdit(course)) {
            items.push({
                label: 'Edit',
                icon: Pencil,
                to: { name: 'courses.edit', params: { id: course.id } },
            });
        }
        if (canDuplicate(course)) {
            items.push({
                label: 'Duplicate',
                icon: Copy,
                onSelect: () => void duplicate(course),
            });
        }
        statusActions(course).forEach((action, index) => {
            const copy = STATUS_ACTIONS[action];
            items.push({
                label: copy.label,
                icon: copy.icon,
                separatorBefore: index === 0 && items.length > 0,
                onSelect: () => void changeStatus(course, action, options.onChanged),
            });
        });
        if (canDelete(course)) {
            items.push({
                label: 'Delete',
                icon: Trash,
                variant: 'danger',
                separatorBefore: items.length > 0,
                onSelect: () => void remove(course, options.onDeleted),
            });
        }

        return items;
    }

    return {
        canEdit,
        canDelete,
        canDuplicate,
        statusActions,
        duplicate,
        changeStatus,
        remove,
        menuItems,
    };
}
