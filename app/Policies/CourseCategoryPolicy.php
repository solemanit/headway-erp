<?php

namespace App\Policies;

use App\Models\CourseCategory;
use App\Models\User;

/**
 * Course categories (course_categories.*). Super Admins pass through Gate::before.
 */
class CourseCategoryPolicy
{
    /** Permissions that may load the categories select box (course forms and course list filters). */
    private const array OPTION_PERMISSIONS = ['course_categories.view', 'courses.view', 'courses.create', 'courses.edit'];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('course_categories.view');
    }

    public function view(User $user, CourseCategory $category): bool
    {
        return $user->checkPermissionTo('course_categories.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('course_categories.create');
    }

    public function update(User $user, CourseCategory $category): bool
    {
        return $user->checkPermissionTo('course_categories.edit');
    }

    public function delete(User $user, CourseCategory $category): bool
    {
        return $user->checkPermissionTo('course_categories.delete');
    }
}
