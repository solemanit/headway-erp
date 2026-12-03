<?php

namespace App\Models\Concerns;

use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Automatically records created / updated / deleted / restored events
 * for the model in the audit_logs table.
 *
 * Optional per-model overrides:
 *   protected array $auditExclude = ['some_column'];   // never recorded
 *   protected array $auditMasked = ['salary'];          // recorded as "********"
 * Hidden attributes (e.g. password) are always masked.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogger::class)->log('created', $model, [], $model->auditFilter($model->getAttributes()));
        });

        static::updated(function (Model $model): void {
            $changes = $model->auditFilter($model->getChanges());
            if ($changes === []) {
                return;
            }

            $old = $model->auditFilter(array_intersect_key($model->getOriginal(), $changes));
            app(AuditLogger::class)->log('updated', $model, $old, $changes);
        });

        static::deleted(function (Model $model): void {
            $event = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting() ? 'soft_deleted' : 'deleted';
            app(AuditLogger::class)->log($event, $model, $model->auditFilter($model->getAttributes()));
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model): void {
                app(AuditLogger::class)->log('restored', $model);
            });
        }
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(\App\Models\AuditLog::class, 'auditable')->latest('created_at');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function auditFilter(array $attributes): array
    {
        $exclude = array_merge(
            ['created_at', 'updated_at', 'remember_token'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
        );

        $filtered = array_diff_key($attributes, array_flip($exclude));

        $masked = array_merge(
            $this->getHidden(),
            property_exists($this, 'auditMasked') ? $this->auditMasked : [],
        );

        foreach ($masked as $attribute) {
            if (array_key_exists($attribute, $filtered)) {
                $filtered[$attribute] = '********';
            }
        }

        return $filtered;
    }
}
