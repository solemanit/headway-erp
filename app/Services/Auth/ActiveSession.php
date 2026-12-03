<?php

namespace App\Services\Auth;

use Carbon\CarbonImmutable;

/**
 * A signed-in browser session of a user (one row of the database "sessions" table).
 * The raw session id is never exposed; $id is a keyed hash of it.
 */
final readonly class ActiveSession
{
    public function __construct(
        public string $id,
        public ?string $ipAddress,
        public ?string $userAgent,
        public ?string $browser,
        public ?string $platform,
        public string $device,
        public CarbonImmutable $lastActivity,
        public bool $isCurrent,
    ) {}
}
