<?php

namespace App\Models\Concerns;

use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Model;

/**
 * Financial records (invoices, payments, installments, journal entries, ...) are
 * permanent: they are cancelled, voided or reversed — never deleted.
 */
trait PreventsDeletion
{
    public static function bootPreventsDeletion(): void
    {
        static::deleting(function (Model $model): void {
            throw new BusinessRuleException(
                class_basename($model).' records are permanent and cannot be deleted. Cancel, void or reverse them instead.',
                409,
            );
        });
    }
}
