<?php

namespace App\Support;

use InvalidArgumentException;
use RoundingMode;

/**
 * Exact decimal arithmetic for monetary values using BCMath.
 *
 * Every public method accepts int|float|string|null and returns a normalized
 * string with exactly two decimals (e.g. "1250.00"). Never use PHP floats for
 * money anywhere in the application — always go through this class.
 */
final class Money
{
    public const int SCALE = 2;

    /** Internal precision used for intermediate multiplication/division. */
    private const int WORK_SCALE = 10;

    public static function of(int|float|string|null $value): string
    {
        return bcround(self::normalize($value), self::SCALE, RoundingMode::HalfAwayFromZero);
    }

    public static function zero(): string
    {
        return '0.00';
    }

    public static function add(int|float|string|null ...$values): string
    {
        $total = '0';
        foreach ($values as $value) {
            $total = bcadd($total, self::normalize($value), self::WORK_SCALE);
        }

        return self::of($total);
    }

    /** @param  iterable<int|float|string|null>  $values */
    public static function sum(iterable $values): string
    {
        $total = '0';
        foreach ($values as $value) {
            $total = bcadd($total, self::normalize($value), self::WORK_SCALE);
        }

        return self::of($total);
    }

    public static function sub(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::of(bcsub(self::normalize($a), self::normalize($b), self::WORK_SCALE));
    }

    public static function mul(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::of(bcmul(self::normalize($a), self::normalize($b), self::WORK_SCALE));
    }

    public static function div(int|float|string|null $a, int|float|string|null $b): string
    {
        $divisor = self::normalize($b);
        if (bccomp($divisor, '0', self::WORK_SCALE) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        return self::of(bcdiv(self::normalize($a), $divisor, self::WORK_SCALE));
    }

    /** Percentage of an amount, rounded half away from zero: percent(1000, 12.5) = "125.00". */
    public static function percent(int|float|string|null $amount, int|float|string|null $percentage): string
    {
        $product = bcmul(self::normalize($amount), self::normalize($percentage), self::WORK_SCALE);

        return self::of(bcdiv($product, '100', self::WORK_SCALE));
    }

    /**
     * Split a total into $parts amounts that sum exactly to the total.
     * Each part is the total divided evenly (truncated to 2 decimals); the
     * rounding remainder is added to the LAST part. split("1000", 3) = ["333.33","333.33","333.34"].
     *
     * @return list<string>
     */
    public static function split(int|float|string|null $total, int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('Parts must be at least 1.');
        }

        $total = self::of($total);
        $base = bcdiv($total, (string) $parts, self::SCALE); // truncates toward zero
        $amounts = array_fill(0, $parts, self::of($base));
        $allocated = bcmul($base, (string) ($parts - 1), self::SCALE);
        $amounts[$parts - 1] = self::sub($total, $allocated);

        return $amounts;
    }

    public static function compare(int|float|string|null $a, int|float|string|null $b): int
    {
        return bccomp(self::of($a), self::of($b), self::SCALE);
    }

    public static function eq(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) === 0;
    }

    public static function gt(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) === 1;
    }

    public static function gte(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) >= 0;
    }

    public static function lt(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) === -1;
    }

    public static function lte(int|float|string|null $a, int|float|string|null $b): bool
    {
        return self::compare($a, $b) <= 0;
    }

    public static function isZero(int|float|string|null $value): bool
    {
        return self::compare($value, '0') === 0;
    }

    public static function isPositive(int|float|string|null $value): bool
    {
        return self::compare($value, '0') === 1;
    }

    public static function isNegative(int|float|string|null $value): bool
    {
        return self::compare($value, '0') === -1;
    }

    public static function max(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::gte($a, $b) ? self::of($a) : self::of($b);
    }

    public static function min(int|float|string|null $a, int|float|string|null $b): string
    {
        return self::lte($a, $b) ? self::of($a) : self::of($b);
    }

    public static function abs(int|float|string|null $value): string
    {
        $value = self::of($value);

        return str_starts_with($value, '-') ? substr($value, 1) : $value;
    }

    public static function negate(int|float|string|null $value): string
    {
        return self::sub('0', $value);
    }

    /** Human display, e.g. format("1250.5") = "BDT 1,250.50". Used in PDFs/exports only. */
    public static function format(int|float|string|null $value, string $currency = 'BDT'): string
    {
        $value = self::of($value);
        $negative = str_starts_with($value, '-');
        [$int, $dec] = explode('.', ltrim($value, '-'));
        $int = number_format((int) $int, 0, '.', ',');

        return trim(($negative ? '-' : '').$currency.' '.$int.'.'.$dec);
    }

    private static function normalize(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                throw new InvalidArgumentException('Monetary value must be finite.');
            }
            $value = number_format($value, self::WORK_SCALE, '.', '');
        }

        $value = trim($value);
        if (preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value) !== 1) {
            throw new InvalidArgumentException("Invalid monetary value [{$value}].");
        }

        return ltrim($value, '+');
    }
}
