<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Course documents (course_documents.*). Super Admins pass through Gate::before.
 *
 * Data scoping: a user who holds course_documents.create/edit/delete but not
 * courses.edit (e.g. an Instructor) may only upload, edit, replace or delete
 * documents of courses whose instructor is the employee record linked to
 * that user (employees.user_id). Viewing/downloading only needs
 * course_documents.view.
 */
class CourseDocumentPolicy
{
    private const string NOT_YOUR_COURSE = 'You can only manage documents of courses you teach.';

    public function viewAny(User $user, Course $course): bool
    {
        return $user->checkPermissionTo('course_documents.view');
    }

    /** Download and preview. */
    public function view(User $user, CourseDocument $document): bool
    {
        return $user->checkPermissionTo('course_documents.view');
    }

    public function create(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course_documents.create');
    }

    /** Edit metadata and replace the file. */
    public function update(User $user, CourseDocument $document): Response
    {
        return $this->manage($user, $this->courseOf($document), 'course_documents.edit');
    }

    public function delete(User $user, CourseDocument $document): Response
    {
        return $this->manage($user, $this->courseOf($document), 'course_documents.delete');
    }

    private function manage(User $user, ?Course $course, string $permission): Response
    {
        if (! $user->checkPermissionTo($permission)) {
            return Response::deny();
        }

        if ($user->checkPermissionTo('courses.edit')) {
            return Response::allow();
        }

        return $course !== null && $this->teaches($user, $course)
            ? Response::allow()
            : Response::deny(self::NOT_YOUR_COURSE);
    }

    /** The course's instructor is the employee record linked to this user. */
    private function teaches(User $user, Course $course): bool
    {
        if ($course->instructor_id === null) {
            return false;
        }

        // Lazy-loaded once per request: the authenticated user instance is shared.
        $employee = $user->employee;

        return $employee !== null && (int) $employee->getKey() === (int) $course->instructor_id;
    }

    private function courseOf(CourseDocument $document): ?Course
    {
        return $document->relationLoaded('course')
            ? $document->course
            : $document->course()->withTrashed()->first(['id', 'instructor_id']);
    }
}
