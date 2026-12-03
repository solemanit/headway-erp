<?php

namespace App\Services\Students;

use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds existing (non-deleted) students that may be the same person as the one
 * being registered.
 *
 * Phones are compared on their digits only, so "01711-223344",
 * "01711 223344", "+880 1711-223344" and "8801711223344" all match each
 * other. Emails and names are compared case-insensitively (names with
 * whitespace collapsed). The SQL only uses REPLACE/LOWER, which behave the
 * same on SQLite and MySQL.
 */
class StudentDuplicateFinder
{
    /** Maximum number of matches returned to the UI. */
    public const int MAX_MATCHES = 10;

    /** Upper bound on rows inspected for a single check (shared family phones, typos...). */
    private const int MAX_CANDIDATES = 50;

    /** Characters allowed by the phone validation rule besides digits (§3.8). */
    private const array PHONE_SEPARATORS = [' ', '-', '(', ')', '+'];

    /**
     * Students with the same phone AND the same name — these block a
     * registration unless the user confirms it is a different person.
     *
     * @return Collection<int, StudentMatch>
     */
    public function strongMatches(string $name, string $phone, ?int $exceptId = null): Collection
    {
        $variants = self::phoneVariants($phone);
        $normalizedName = self::normalizeName($name);
        if ($variants === [] || $normalizedName === '') {
            return collect();
        }

        return Student::query()
            ->whereIn($this->phoneDigitsExpression(), $variants)
            ->whereRaw('LOWER('.$this->column('name').') = ?', [$normalizedName])
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->orderByDesc('registration_date')
            ->orderByDesc('id')
            ->limit(self::MAX_MATCHES)
            ->get()
            ->map(fn (Student $student): StudentMatch => $this->matchFor($student, $variants, null, $normalizedName))
            ->values();
    }

    /**
     * Students sharing the phone or the email. Each match also reports whether
     * the name is the same. Strong matches (name + phone) come first.
     *
     * @return Collection<int, StudentMatch>
     */
    public function find(?string $phone, ?string $email, ?string $name, ?int $exceptId = null): Collection
    {
        $variants = $phone !== null ? self::phoneVariants($phone) : [];
        $email = self::normalizeEmail($email);
        $normalizedName = $name !== null ? self::normalizeName($name) : '';

        if ($variants === [] && $email === null) {
            return collect();
        }

        $candidates = Student::query()
            ->where(function (Builder $query) use ($variants, $email): void {
                if ($variants !== []) {
                    $query->orWhereIn($this->phoneDigitsExpression(), $variants);
                }
                if ($email !== null) {
                    $query->orWhereRaw('LOWER('.$this->column('email').') = ?', [$email]);
                }
            })
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->orderByDesc('registration_date')
            ->orderByDesc('id')
            ->limit(self::MAX_CANDIDATES)
            ->get();

        return $candidates
            ->map(fn (Student $student): StudentMatch => $this->matchFor(
                $student,
                $variants,
                $email,
                $normalizedName !== '' ? $normalizedName : null,
            ))
            ->sortBy(fn (StudentMatch $match): int => match (true) {
                $match->isStrong() => 0,
                $match->matched(StudentMatch::ON_PHONE) && $match->matched(StudentMatch::ON_EMAIL) => 1,
                default => 2,
            })
            ->take(self::MAX_MATCHES)
            ->values();
    }

    /**
     * Digit strings under which the phone may be stored: the digits as typed
     * plus the local/international form of a Bangladeshi mobile number
     * (01XXXXXXXXX <-> 8801XXXXXXXXX).
     *
     * @return list<string>
     */
    public static function phoneVariants(string $phone): array
    {
        $digits = self::phoneDigits($phone);
        if ($digits === '') {
            return [];
        }

        $variants = [$digits];
        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            $variants[] = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            $variants[] = '88'.$digits;
        }

        return $variants;
    }

    public static function phoneDigits(?string $phone): string
    {
        return (string) preg_replace('/\D+/', '', (string) $phone);
    }

    public static function normalizeName(?string $name): string
    {
        return mb_strtolower(Str::squish((string) $name));
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' ? $email : null;
    }

    /**
     * @param  list<string>  $phoneVariants
     */
    private function matchFor(Student $student, array $phoneVariants, ?string $email, ?string $normalizedName): StudentMatch
    {
        $matchedOn = [];

        if ($phoneVariants !== [] && in_array(self::phoneDigits($student->phone), $phoneVariants, true)) {
            $matchedOn[] = StudentMatch::ON_PHONE;
        }
        if ($email !== null && self::normalizeEmail($student->email) === $email) {
            $matchedOn[] = StudentMatch::ON_EMAIL;
        }
        if ($normalizedName !== null && self::normalizeName($student->name) === $normalizedName) {
            $matchedOn[] = StudentMatch::ON_NAME;
        }

        return new StudentMatch($student, $matchedOn);
    }

    /** students.phone with every allowed separator removed (portable SQL). */
    private function phoneDigitsExpression(): Expression
    {
        $sql = $this->column('phone');
        foreach (self::PHONE_SEPARATORS as $separator) {
            $sql = "REPLACE({$sql}, '{$separator}', '')";
        }

        return DB::raw($sql);
    }

    private function column(string $column): string
    {
        $model = new Student;

        return $model->getConnection()->getQueryGrammar()->wrap($model->qualifyColumn($column));
    }
}
