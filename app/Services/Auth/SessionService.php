<?php

namespace App\Services\Auth;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Browser sessions (database session driver) and personal access tokens of a user:
 * listing, revoking one, revoking all but the current one, and terminating
 * every way a user is signed in (deactivation, password resets).
 */
class SessionService
{
    public function __construct(private readonly UserAgentParser $parser) {}

    /** Sessions can only be enumerated when they are stored in the database. */
    public function supportsSessionListing(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * Non-expired sessions of the user, most recently active first.
     *
     * @return Collection<int, ActiveSession>
     */
    public function sessionsFor(User $user, ?string $currentSessionId): Collection
    {
        if (! $this->supportsSessionListing()) {
            return collect();
        }

        $cutoff = CarbonImmutable::now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp();

        return $this->sessionsTable()
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', $cutoff)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (stdClass $row): ActiveSession => $this->toActiveSession($row, $currentSessionId))
            ->values();
    }

    /**
     * End one of the user's other sessions, addressed by its public identifier.
     *
     * @throws NotFoundHttpException when the identifier does not belong to the user
     * @throws BusinessRuleException when it is the session making the request
     */
    public function destroySession(User $user, string $identifier, ?string $currentSessionId): void
    {
        $sessionId = $this->supportsSessionListing()
            ? $this->sessionsTable()
                ->where('user_id', $user->getKey())
                ->pluck('id')
                ->first(fn (string $id): bool => hash_equals($this->publicIdentifier($id), $identifier))
            : null;

        if ($sessionId === null) {
            throw new NotFoundHttpException('Session not found.');
        }

        if ($currentSessionId !== null && hash_equals($sessionId, $currentSessionId)) {
            throw new BusinessRuleException(
                'You cannot end your current session here. Sign out instead.',
                422,
                [],
                'current_session',
            );
        }

        $this->sessionsTable()->where('id', $sessionId)->delete();
    }

    /** Delete every stored session of the user except the given one. */
    public function destroyOtherSessions(User $user, ?string $exceptSessionId): int
    {
        if (! $this->supportsSessionListing()) {
            return 0;
        }

        return $this->sessionsTable()
            ->where('user_id', $user->getKey())
            ->when($exceptSessionId !== null, fn (Builder $query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }

    /** @return EloquentCollection<int, PersonalAccessToken> */
    public function tokensFor(User $user): EloquentCollection
    {
        /** @var EloquentCollection<int, PersonalAccessToken> */
        return $user->tokens()->latest('id')->get();
    }

    /** @throws NotFoundHttpException when the token does not belong to the user */
    public function revokeToken(User $user, int $tokenId): void
    {
        $token = $user->tokens()->whereKey($tokenId)->first();

        if ($token === null) {
            throw new NotFoundHttpException('Token not found.');
        }

        $token->delete();
    }

    /** Revoke all personal access tokens of the user, optionally keeping one. */
    public function revokeTokens(User $user, ?int $exceptTokenId = null): int
    {
        return $user->tokens()
            ->when($exceptTokenId !== null, fn ($query) => $query->whereKeyNot($exceptTokenId))
            ->delete();
    }

    /**
     * Sign the user out everywhere except the current session/token: other
     * database sessions, other API tokens and "remember me" cookies.
     */
    public function terminateOthers(User $user, ?string $currentSessionId, ?int $currentTokenId): void
    {
        $this->destroyOtherSessions($user, $currentSessionId);
        $this->revokeTokens($user, $currentTokenId);
        $this->cycleRememberToken($user);
    }

    /** Sign the user out of every session and revoke every API token. */
    public function terminateAll(User $user): void
    {
        $this->destroyOtherSessions($user, null);
        $this->revokeTokens($user);
        $this->cycleRememberToken($user);
    }

    /** The id of the personal access token authenticating the request, if any. */
    public function currentTokenId(User $user): ?int
    {
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken && $token->exists ? (int) $token->getKey() : null;
    }

    /** Stable, non-reversible identifier for a session id (the raw id would allow session hijacking). */
    public function publicIdentifier(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    /** Invalidates "remember me" cookies issued before now. */
    private function cycleRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    /** @param  stdClass  $row  {id, ip_address, user_agent, last_activity} of the sessions table */
    private function toActiveSession(stdClass $row, ?string $currentSessionId): ActiveSession
    {
        $agent = $this->parser->parse($row->user_agent);

        return new ActiveSession(
            id: $this->publicIdentifier($row->id),
            ipAddress: $row->ip_address,
            userAgent: $row->user_agent,
            browser: $agent['browser'],
            platform: $agent['platform'],
            device: $agent['device'],
            lastActivity: CarbonImmutable::createFromTimestamp((int) $row->last_activity, config('app.timezone')),
            isCurrent: $currentSessionId !== null && hash_equals($row->id, $currentSessionId),
        );
    }

    private function sessionsTable(): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }
}
