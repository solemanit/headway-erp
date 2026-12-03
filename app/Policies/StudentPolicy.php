<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

/**
 * Authorization for the Students module (docs/ARCHITECTURE.md §5.4).
 * Super Admins bypass this policy via Gate::before.
 *
 *   viewAny / view            students.view
 *   create                    students.create
 *   update / changeStatus     students.edit (photo upload included)
 *   delete                    students.delete
 *   print                     students.print (registration form PDF)
 *   export                    students.export
 *   options                   students.view or enrollments.create (enrollment wizard)
 *   checkDuplicates           students.create or students.edit (registration/edit forms)
 *   viewEnrollments           students.view + enrollments.view
 *   viewInvoices              students.view + invoices.view
 *   viewPayments              students.view + payments.view
 */
class StudentPolicy
{
    /** Permissions that may load the student select box. */
    private const array OPTION_PERMISSIONS = ['students.view', 'enrollments.create'];

    /** Permissions that may run the duplicate check while filling a form. */
    private const array DUPLICATE_CHECK_PERMISSIONS = ['students.create', 'students.edit'];

    public function viewAny(User $actor): bool
    {
        return $actor->checkPermissionTo('students.view');
    }

    public function view(User $actor, Student $student): bool
    {
        return $actor->checkPermissionTo('students.view');
    }

    public function create(User $actor): bool
    {
        return $actor->checkPermissionTo('students.create');
    }

    public function update(User $actor, Student $student): bool
    {
        return $actor->checkPermissionTo('students.edit');
    }

    public function changeStatus(User $actor, Student $student): bool
    {
        return $actor->checkPermissionTo('students.edit');
    }

    public function delete(User $actor, Student $student): bool
    {
        return $actor->checkPermissionTo('students.delete');
    }

    public function print(User $actor, Student $student): bool
    {
        return $actor->checkPermissionTo('students.print');
    }

    public function export(User $actor): bool
    {
        return $actor->checkPermissionTo('students.export');
    }

    public function options(User $actor): bool
    {
        return $actor->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function checkDuplicates(User $actor): bool
    {
        return $actor->hasAnyPermission(self::DUPLICATE_CHECK_PERMISSIONS);
    }

    public function viewEnrollments(User $actor, Student $student): bool
    {
        return $this->viewWith($actor, 'enrollments.view');
    }

    public function viewInvoices(User $actor, Student $student): bool
    {
        return $this->viewWith($actor, 'invoices.view');
    }

    public function viewPayments(User $actor, Student $student): bool
    {
        return $this->viewWith($actor, 'payments.view');
    }

    private function viewWith(User $actor, string $permission): bool
    {
        return $actor->checkPermissionTo('students.view') && $actor->checkPermissionTo($permission);
    }
}
