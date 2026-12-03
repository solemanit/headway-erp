<?php

namespace App\Services\Students;

use App\Models\Student;

/**
 * An existing student that looks like the person being registered, with the
 * fields that matched (phone, email, name).
 */
final readonly class StudentMatch
{
    public const string ON_PHONE = 'phone';

    public const string ON_EMAIL = 'email';

    public const string ON_NAME = 'name';

    /**
     * @param  list<string>  $matchedOn  subset of phone, email, name (in that order)
     */
    public function __construct(
        public Student $student,
        public array $matchedOn,
    ) {}

    /** Same name and same phone: registering needs an explicit confirmation. */
    public function isStrong(): bool
    {
        return $this->matched(self::ON_PHONE) && $this->matched(self::ON_NAME);
    }

    public function matched(string $field): bool
    {
        return in_array($field, $this->matchedOn, true);
    }
}
