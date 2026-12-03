import {
    fetchCourseCategoryOptions,
    fetchCourseOptions,
    fetchEmployeeOptions,
} from '@/api/academic';
import type { SelectOptionInput } from '@/components/ui/types';

export interface CourseOptionLoaderOptions {
    /** Describe courses that are not discount-eligible. */
    markIneligible?: boolean;
    /** Disable courses that are not discount-eligible (promotion forms)… */
    disableIneligible?: boolean;
    /** …except this one (the promotion's current course is accepted unchanged). */
    allowId?: number | null;
}

/** Active courses for RemoteSelect (GET /courses/options). */
export async function loadCourseOptions(
    search: string,
    options: CourseOptionLoaderOptions = {},
): Promise<SelectOptionInput[]> {
    const response = await fetchCourseOptions(search);

    return response.data.map((course) => {
        const ineligible = !course.is_discount_eligible;
        return {
            value: course.id,
            label: course.label,
            description:
                ineligible && (options.markIneligible || options.disableIneligible)
                    ? 'Not eligible for discounts'
                    : undefined,
            disabled:
                ineligible &&
                options.disableIneligible === true &&
                course.id !== options.allowId,
        };
    });
}

/** Active course categories for RemoteSelect (GET /course-categories/options). */
export async function loadCategoryOptions(
    search: string,
): Promise<SelectOptionInput[]> {
    const response = await fetchCourseCategoryOptions(search);

    return response.data.map((category) => ({
        value: category.id,
        label: category.label,
    }));
}

/** Active employees (optionally instructors only) for RemoteSelect (GET /employees/options). */
export async function loadEmployeeOptions(
    search: string,
    instructorsOnly = false,
): Promise<SelectOptionInput[]> {
    const response = await fetchEmployeeOptions(search, instructorsOnly);

    return response.data.map((employee) => ({
        value: employee.id,
        label: employee.label,
    }));
}
