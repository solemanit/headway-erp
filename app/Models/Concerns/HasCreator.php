<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Auth;

/**
 * Stamps `created_by` (on create) and `updated_by` (on create and update) with
 * the authenticated user's id.
 *
 * A column is stamped only when the model lists it in $fillable, which is how
 * models declare that their table has it (e.g. invoices have `created_by` but
 * no `updated_by`). A value set explicitly by the caller is never overwritten,
 * so services running without an authenticated user (queued jobs, console
 * commands) can still attribute a record to someone.
 */
trait HasCreator
{
    public static function bootHasCreator(): void
    {
        static::creating(function (self $model): void {
            $userId = Auth::id();
            if ($userId === null) {
                return;
            }

            foreach (['created_by', 'updated_by'] as $column) {
                if ($model->stampsUserColumn($column) && $model->getAttribute($column) === null) {
                    $model->setAttribute($column, $userId);
                }
            }
        });

        static::updating(function (self $model): void {
            $userId = Auth::id();
            if ($userId === null || ! $model->stampsUserColumn('updated_by') || $model->isDirty('updated_by')) {
                return;
            }

            $model->setAttribute('updated_by', $userId);
        });
    }

    public function stampsUserColumn(string $column): bool
    {
        return in_array($column, $this->getFillable(), true);
    }
}
