<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Spells out monetary amounts in English words using the Bangladeshi
 * (South Asian) numbering system: Thousand, Lakh (1,00,000) and Crore
 * (1,00,00,000). Used on vouchers and money receipts.
 *
 *   AmountInWords::bdt('120500.50') === 'Taka One Lakh Twenty Thousand Five Hundred and Fifty Paisa Only'
 *   AmountInWords::bdt('12345678.90') === 'Taka One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight and Ninety Paisa Only'
 *   AmountInWords::bdt('0') === 'Taka Zero Only'
 *
 * Amounts are normalized with App\Support\Money (2 decimals, half away from
 * zero) and processed as strings with BCMath — never as floats. Crore counts
 * of 100 or more are themselves spelled in the same system
 * ("One Lakh Crore" = 1,00,000,00,00,000).
 */
final class AmountInWords
{
    private const array ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const array TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** Taka amount in words, e.g. "Taka One Thousand Two Hundred Fifty and Fifty Paisa Only". */
    public static function bdt(int|float|string|null $amount): string
    {
        $value = Money::of($amount);
        $negative = str_starts_with($value, '-');
        [$taka, $paisa] = explode('.', ltrim($value, '-'));

        $words = 'Taka '.self::integer($taka);
        if ((int) $paisa > 0) {
            $words .= ' and '.self::belowHundred((int) $paisa).' Paisa';
        }

        return ($negative ? 'Minus ' : '').$words.' Only';
    }

    /** A non-negative whole number (digit string) in words, "Zero" for 0. */
    public static function integer(string $digits): string
    {
        if (preg_match('/^\d+$/', $digits) !== 1) {
            throw new InvalidArgumentException("Invalid whole number [{$digits}].");
        }

        $digits = ltrim($digits, '0');

        return $digits === '' ? 'Zero' : self::spell($digits);
    }

    /** Spells a positive whole number given as a digit string without leading zeros. */
    private static function spell(string $number): string
    {
        $parts = [];

        $crore = bcdiv($number, '10000000', 0);
        $rest = (int) bcmod($number, '10000000');

        if (bccomp($crore, '0') === 1) {
            $parts[] = self::spell($crore).' Crore';
        }

        $lakh = intdiv($rest, 100000);
        $rest %= 100000;
        if ($lakh > 0) {
            $parts[] = self::belowHundred($lakh).' Lakh';
        }

        $thousand = intdiv($rest, 1000);
        $rest %= 1000;
        if ($thousand > 0) {
            $parts[] = self::belowHundred($thousand).' Thousand';
        }

        $hundred = intdiv($rest, 100);
        $rest %= 100;
        if ($hundred > 0) {
            $parts[] = self::ONES[$hundred].' Hundred';
        }

        if ($rest > 0) {
            $parts[] = self::belowHundred($rest);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $number): string
    {
        if ($number < 20) {
            return self::ONES[$number];
        }

        $tens = self::TENS[intdiv($number, 10)];
        $ones = $number % 10;

        return $ones === 0 ? $tens : $tens.' '.self::ONES[$ones];
    }
}
