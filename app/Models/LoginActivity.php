<?php

namespace App\Models;

use App\Enums\LoginStatus;
use App\Exceptions\BusinessRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of every authentication attempt (success, failed,
 * blocked) and sign-out. Written by App\Services\Auth\LoginActivityRecorder.
 * Rows older than the retention period are removed by `model:prune`.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $email
 * @property LoginStatus $status
 * @property string|null $reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class LoginActivity extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Days of history kept before `php artisan model:prune` removes rows. */
    public const int RETENTION_DAYS = 365;

    protected $fillable = [
        'user_id', 'email', 'status', 'reason', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'status' => LoginStatus::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new BusinessRuleException('Login activity records are immutable.', 409));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @param  Builder<self>  $query */
    public function scopeStatus(Builder $query, LoginStatus $status): void
    {
        $query->where('status', $status->value);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
