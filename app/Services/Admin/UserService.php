<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * User administration (users.* permissions). Authorization (permissions,
 * Super Admin protection, privilege escalation) is enforced by UserPolicy;
 * this service enforces the rules that apply to everyone, Super Admins
 * included: no self-deactivation/deletion/demotion and never losing the
 * last active Super Admin.
 */
class UserService
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, User> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(User::query()->with(['roles.permissions', 'permissions']))
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::callback('role', function (Builder $query, mixed $value): void {
                    $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', (array) $value));
                }),
            )
            ->allowedSorts('name', 'email', 'created_at', 'last_login_at')
            ->defaultSort('name')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Active users for select boxes (max 50).
     *
     * @return Collection<int, User>
     */
    public function options(?string $search): Collection
    {
        return User::query()
            ->active()
            ->search($search)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'email']);
    }

    /**
     * @param  array{name: string, email: string, phone: string|null, password: string, status: string|null, roles: list<string>}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'status' => $data['status'] ?? UserStatus::Active->value,
            ]);

            $roles = $this->normalizeRoles($data['roles']);
            if ($roles !== []) {
                $user->syncRoles($roles);
                $this->audit->log('user.roles_updated', $user, ['roles' => []], ['roles' => $roles], [
                    'added' => $roles,
                    'removed' => [],
                ]);
            }

            return $user->load(['roles.permissions', 'permissions']);
        });
    }

    /**
     * @param  array{name: string, email: string, phone: string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        $user->fill($data)->save();

        return $user->load(['roles.permissions', 'permissions']);
    }

    /** Soft-deletes the account and signs it out everywhere. */
    public function delete(User $user, User $actor): void
    {
        $this->ensureNotSelf($user, $actor, 'You cannot delete your own account.');

        DB::transaction(function () use ($user): void {
            $this->ensureNotLastActiveSuperAdmin($user, 'The last active Super Admin cannot be deleted.');
            $this->sessions->terminateAll($user);
            $user->delete();
        });
    }

    public function activate(User $user): User
    {
        if ($user->status === UserStatus::Active) {
            throw new BusinessRuleException('This user is already active.', 409, [], 'already_active');
        }

        DB::transaction(function () use ($user): void {
            $old = $user->status->value;
            $user->forceFill(['status' => UserStatus::Active])->saveQuietly();
            $this->audit->log('user.activated', $user, ['status' => $old], ['status' => UserStatus::Active->value]);
        });

        return $user->load(['roles.permissions', 'permissions']);
    }

    /** Deactivates the account, revoking all of its API tokens and database sessions. */
    public function deactivate(User $user, User $actor): User
    {
        $this->ensureNotSelf($user, $actor, 'You cannot deactivate your own account.');

        if ($user->status === UserStatus::Inactive) {
            throw new BusinessRuleException('This user is already inactive.', 409, [], 'already_inactive');
        }

        DB::transaction(function () use ($user): void {
            $this->ensureNotLastActiveSuperAdmin($user, 'The last active Super Admin cannot be deactivated.');

            $old = $user->status->value;
            $user->forceFill(['status' => UserStatus::Inactive])->saveQuietly();
            $this->sessions->terminateAll($user);
            $this->audit->log('user.deactivated', $user, ['status' => $old], ['status' => UserStatus::Inactive->value]);
        });

        return $user->load(['roles.permissions', 'permissions']);
    }

    /**
     * Replaces the user's roles.
     *
     * @param  list<string>  $roles  role names (validated to exist)
     */
    public function syncRoles(User $user, array $roles, User $actor): User
    {
        $this->ensureNotSelf($user, $actor, 'You cannot change your own roles.');

        $roles = $this->normalizeRoles($roles);
        $current = $this->normalizeRoles($user->getRoleNames()->all());

        DB::transaction(function () use ($user, $roles, $current): void {
            if (in_array(User::SUPER_ADMIN_ROLE, $current, true) && ! in_array(User::SUPER_ADMIN_ROLE, $roles, true)) {
                $this->ensureNotLastActiveSuperAdmin($user, 'The last active Super Admin cannot lose the Super Admin role.');
            }

            $user->syncRoles($roles);

            $this->audit->log('user.roles_updated', $user, ['roles' => $current], ['roles' => $roles], [
                'added' => array_values(array_diff($roles, $current)),
                'removed' => array_values(array_diff($current, $roles)),
            ]);
        });

        return $user->unsetRelation('roles')->load(['roles.permissions', 'permissions']);
    }

    /** Sets a new password chosen by an administrator and signs the user out everywhere. */
    public function resetPassword(User $user, string $password, User $actor): void
    {
        $this->ensureNotSelf($user, $actor, 'Use your profile to change your own password.');

        DB::transaction(function () use ($user, $password): void {
            $user->forceFill(['password' => $password])->saveQuietly();
            $this->sessions->terminateAll($user);
            $this->audit->log('user.password_reset', $user, [], [], ['via' => 'administrator']);
        });
    }

    private function ensureNotSelf(User $user, User $actor, string $message): void
    {
        if ($user->is($actor)) {
            throw new BusinessRuleException($message, 422, [], 'self_action_forbidden');
        }
    }

    /**
     * Must run inside the caller's transaction: locks the active Super Admin rows
     * so two concurrent requests cannot remove the last two Super Admins.
     */
    private function ensureNotLastActiveSuperAdmin(User $user, string $message): void
    {
        if (! $user->isSuperAdmin() || ! $user->isActive()) {
            return;
        }

        $others = User::query()
            ->superAdmins()
            ->active()
            ->whereKeyNot($user->getKey())
            ->lockForUpdate()
            ->pluck('id');

        if ($others->isEmpty()) {
            throw new BusinessRuleException($message, 422, [], 'last_super_admin');
        }
    }

    /**
     * @param  array<int, string>  $roles
     * @return list<string>
     */
    private function normalizeRoles(array $roles): array
    {
        $roles = array_values(array_unique(array_map('strval', $roles)));
        sort($roles);

        return $roles;
    }
}
