<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * Staff login account (SPA session or API token), authorized through Spatie roles.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $avatar_path
 * @property UserStatus $status
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $last_login_ip
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read string|null $avatar_url
 * @property-read Employee|null $employee
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    public const SUPER_ADMIN_ROLE = 'Super Admin';

    /** Disk holding profile pictures (publicly reachable via storage:link). */
    public const string AVATAR_DISK = 'public';

    public const string AVATAR_DIRECTORY = 'avatars';

    /** Spatie permissions are always resolved on the web guard (SPA session and API tokens). */
    protected string $guard_name = 'web';

    protected $fillable = [
        'name', 'email', 'phone', 'avatar_path', 'status', 'password',
        'email_verified_at', 'last_login_at', 'last_login_ip',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** @var list<string> */
    protected array $auditExclude = ['last_login_at', 'last_login_ip'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    /** Canonical form used for storage, lookups and uniqueness checks. */
    public static function normalizeEmail(?string $email): string
    {
        return Str::lower(trim((string) $email));
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active && ! $this->trashed();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::SUPER_ADMIN_ROLE);
    }

    /**
     * Every permission the user effectively holds (via roles or directly), sorted.
     * A Super Admin holds every permission of the guard (Gate::before grants all).
     *
     * @return list<string>
     */
    public function effectivePermissionNames(): array
    {
        $names = $this->isSuperAdmin()
            ? Permission::query()->where('guard_name', $this->guard_name)->pluck('name')
            : $this->getAllPermissions()->pluck('name');

        return array_values($names->map(fn (mixed $name): string => (string) $name)->unique()->sort()->all());
    }

    /**
     * Whether the user holds every one of the given permissions (used to prevent
     * privilege escalation when delegating roles or permissions).
     *
     * @param  iterable<string>  $permissionNames
     */
    public function holdsAllPermissions(iterable $permissionNames): bool
    {
        $names = collect($permissionNames)->unique()->values()->all();

        if ($names === [] || $this->isSuperAdmin()) {
            return true;
        }

        return array_diff($names, $this->effectivePermissionNames()) === [];
    }

    /** @return HasOne<Employee, $this> */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** @return HasMany<LoginActivity, $this> */
    public function loginActivities(): HasMany
    {
        return $this->hasMany(LoginActivity::class)->latest('created_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', UserStatus::Active->value);
    }

    /** @param  Builder<self>  $query */
    public function scopeInactive(Builder $query): void
    {
        $query->where('status', UserStatus::Inactive->value);
    }

    /**
     * Partial match on name, email or phone (LIKE is case-insensitive on SQLite and MySQL *_ci collations).
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';
        $query->where(function (Builder $query) use ($like): void {
            $query->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like);
        });
    }

    /** @param  Builder<self>  $query */
    public function scopeSuperAdmins(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', self::SUPER_ADMIN_ROLE));
    }

    /**
     * Emails are stored trimmed and lower-cased so lookups are portable across databases.
     *
     * @return Attribute<string, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : self::normalizeEmail($value),
        );
    }

    /**
     * Public URL of the profile picture, or null when none was uploaded.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->avatar_path
                ? Storage::disk(self::AVATAR_DISK)->url($this->avatar_path)
                : null,
        );
    }
}
