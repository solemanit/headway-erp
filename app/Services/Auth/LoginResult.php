<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Outcome of a successful login: the user and, in token mode, the plain-text
 * personal access token (shown once, never stored in plain text).
 */
final readonly class LoginResult
{
    public function __construct(
        public User $user,
        public ?string $plainTextToken = null,
    ) {}

    public function issuedToken(): bool
    {
        return $this->plainTextToken !== null;
    }
}
