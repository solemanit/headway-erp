<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Audit log entries are read-only: there are no create/update/delete abilities.
 * Super Admins pass through Gate::before.
 */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('audit_logs.view');
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        return $user->can('audit_logs.view');
    }

    public function export(User $user): bool
    {
        return $user->can('audit_logs.export');
    }
}
