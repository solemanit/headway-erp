<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes immutable audit trail entries.
 *
 * Model CRUD is captured automatically by App\Models\Concerns\Auditable.
 * Use this class directly for business events, e.g.:
 *   app(AuditLogger::class)->log('invoice.cancelled', $invoice, ['status' => 'unpaid'], ['status' => 'cancelled'], ['reason' => $reason]);
 */
class AuditLogger
{
    private static bool $enabled = true;

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $meta
     */
    public function log(string $event, ?Model $subject = null, array $oldValues = [], array $newValues = [], array $meta = []): ?AuditLog
    {
        if (! self::$enabled) {
            return null;
        }

        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'user_id' => Auth::id(),
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'meta' => $meta === [] ? null : $meta,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            'url' => $request ? mb_substr($request->fullUrl(), 0, 2000) : null,
        ]);
    }

    /**
     * Run a callback without writing audit entries (used by seeders only).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = self::$enabled;
        self::$enabled = false;

        try {
            return $callback();
        } finally {
            self::$enabled = $previous;
        }
    }
}
