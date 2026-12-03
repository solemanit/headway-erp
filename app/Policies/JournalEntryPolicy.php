<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;

/**
 * Journal vouchers (journal_entries.* permissions): create/edit drafts,
 * delete drafts (journal_entries.delete), post and reverse
 * (journal_entries.approve), print. Lifecycle rules (only drafts are editable,
 * system entries are never edited or manually reversed) are enforced by
 * App\Services\Accounting\JournalService with 409 responses.
 */
class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('journal_entries.view');
    }

    public function view(User $user, JournalEntry $entry): bool
    {
        return $user->checkPermissionTo('journal_entries.view');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('journal_entries.create');
    }

    public function update(User $user, JournalEntry $entry): bool
    {
        return $user->checkPermissionTo('journal_entries.edit');
    }

    public function delete(User $user, JournalEntry $entry): bool
    {
        return $user->checkPermissionTo('journal_entries.delete');
    }

    /** Post a draft or reverse a posted voucher. */
    public function approve(User $user, ?JournalEntry $entry = null): bool
    {
        return $user->checkPermissionTo('journal_entries.approve');
    }

    public function print(User $user, JournalEntry $entry): bool
    {
        return $user->checkPermissionTo('journal_entries.print');
    }
}
