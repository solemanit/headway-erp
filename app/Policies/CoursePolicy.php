<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

/**
 * Courses (courses.*) and their modules. Super Admins pass through Gate::before.
 *
 *  - viewAny / view / statistics / modules (read) → courses.view
 *  - create / duplicate                            → courses.create
 *  - update / activate / deactivate / archive /
 *    modules (write)                               → courses.edit
 *  - delete                                        → courses.delete
 *  - export                                        → courses.export
 */
class CoursePolicy
{
    /** Permissions that may load the course select box (enrollment, batch and promotion forms). */
    private const array OPTION_PERMISSIONS = [
        'courses.view', 'enrollments.create', 'enrollments.edit', 'batches.create', 'batches.edit',
        'promotions.create', 'promotions.edit',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('courses.view');
    }

    public function view(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('courses.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('courses.create');
    }

    public function duplicate(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('courses.create');
    }

    public function update(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('courses.edit');
    }

    /** Activate, deactivate and archive. */
    public function changeStatus(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('courses.edit');
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('courses.delete');
    }

    public function export(User $user): bool
    {
        return $user->checkPermissionTo('courses.export');
    }
}
