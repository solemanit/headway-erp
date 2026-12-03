import type {
    Course,
    CourseStatus,
    DurationUnit,
} from '@/types/academic';

/** Every course status (list filter). */
export const COURSE_STATUS_OPTIONS: ReadonlyArray<{
    value: CourseStatus;
    label: string;
}> = [
    { value: 'draft', label: 'Draft' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
    { value: 'archived', label: 'Archived' },
];

/** Statuses a new course may start in (archiving is an action). */
export const NEW_COURSE_STATUS_OPTIONS: ReadonlyArray<{
    value: CourseStatus;
    label: string;
    description: string;
}> = [
    {
        value: 'draft',
        label: 'Draft',
        description: 'Being prepared; not offered for enrollment yet.',
    },
    {
        value: 'active',
        label: 'Active',
        description: 'Offered for enrollments, batches and promotions.',
    },
    {
        value: 'inactive',
        label: 'Inactive',
        description: 'Kept on record but not offered.',
    },
];

export const DURATION_UNIT_OPTIONS: ReadonlyArray<{
    value: DurationUnit;
    label: string;
}> = [
    { value: 'days', label: 'Days' },
    { value: 'weeks', label: 'Weeks' },
    { value: 'months', label: 'Months' },
];

export type CourseStatusAction = 'activate' | 'deactivate' | 'archive';

const STATUS_ACTIONS: readonly CourseStatusAction[] = [
    'activate',
    'deactivate',
    'archive',
];

/**
 * Status actions valid for the course right now. The API's `can` hints
 * (permission + current status) win; without them the documented
 * transitions apply: draft/inactive/archived → active, active → inactive,
 * anything but archived → archived.
 */
export function availableStatusActions(
    course: Pick<Course, 'status' | 'can'>,
    canEdit: boolean,
): CourseStatusAction[] {
    const hints = course.can;
    if (hints) {
        return STATUS_ACTIONS.filter((action) => hints[action]);
    }
    if (!canEdit) {
        return [];
    }

    return STATUS_ACTIONS.filter((action) => {
        switch (action) {
            case 'activate':
                return course.status !== 'active';
            case 'deactivate':
                return course.status === 'active';
            default:
                return course.status !== 'archived';
        }
    });
}

/** Display label for a course duration when the API label is missing: "3 Months". */
export function durationLabel(
    duration: number | null | undefined,
    unit: DurationUnit,
): string {
    if (duration === null || duration === undefined) {
        return '—';
    }
    const singular = unit.slice(0, -1);
    const word = duration === 1 ? singular : unit;

    return `${duration} ${word.charAt(0).toUpperCase()}${word.slice(1)}`;
}
