<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{int|float|string|null, string}> */
    public static function normalizationCases(): array
    {
        return [
            'integer' => [12, '12.00'],
            'negative integer' => [-7, '-7.00'],
            'zero integer' => [0, '0.00'],
            'string integer' => ['1250', '1250.00'],
            'one decimal' => ['1250.5', '1250.50'],
            'two decimals' => ['99.99', '99.99'],
            'leading plus' => ['+5', '5.00'],
            'leading dot' => ['.5', '0.50'],
            'negative leading dot' => ['-.5', '-0.50'],
            'trailing dot' => ['5.', '5.00'],
            'surrounding whitespace' => [' 7.1 ', '7.10'],
            'leading zeros' => ['00012.30', '12.30'],
            'null is zero' => [null, '0.00'],
            'empty string is zero' => ['', '0.00'],
            'float' => [0.1 + 0.2, '0.30'],
            'negative zero float' => [-0.0, '0.00'],
            'large value' => ['9999999999999.99', '9999999999999.99'],
        ];
    }

    #[DataProvider('normalizationCases')]
    public function test_of_normalizes_to_two_decimals(int|float|string|null $input, string $expected): void
    {
        $this->assertSame($expected, Money::of($input));
    }

    /** @return array<string, array{string, string}> */
    public static function roundingCases(): array
    {
        return [
            'half up positive' => ['1.005', '1.01'],
            'half away from zero negative' => ['-1.005', '-1.01'],
            'classic float trap' => ['2.675', '2.68'],
            'classic float trap negative' => ['-2.675', '-2.68'],
            'half cent positive' => ['0.005', '0.01'],
            'half cent negative' => ['-0.005', '-0.01'],
            'below half positive' => ['0.004', '0.00'],
            'below half negative never negative zero' => ['-0.004', '0.00'],
            'below half negative long' => ['-0.0049', '0.00'],
            'carry into integer' => ['1.995', '2.00'],
            'carry into integer negative' => ['-1.995', '-2.00'],
            'carry across many digits' => ['999999999999.995', '1000000000000.00'],
            'many decimals down' => ['10.123456789', '10.12'],
            'many decimals up' => ['10.125000001', '10.13'],
        ];
    }

    #[DataProvider('roundingCases')]
    public function test_rounds_half_away_from_zero(string $input, string $expected): void
    {
        $this->assertSame($expected, Money::of($input));
    }

    public function test_zero(): void
    {
        $this->assertSame('0.00', Money::zero());
    }

    public function test_add_accepts_any_number_of_values_and_rounds_once(): void
    {
        $this->assertSame('0.00', Money::add());
        $this->assertSame('3.00', Money::add('1', 2));
        $this->assertSame('0.30', Money::add('0.1', '0.2'));
        $this->assertSame('-5.25', Money::add('10.25', '-15.50'));
        $this->assertSame('100.01', Money::add('100', null, '0.01'));
        // Internal precision is kept until the final rounding: 0.004 + 0.004 = 0.008 -> 0.01
        $this->assertSame('0.01', Money::add('0.004', '0.004'));
    }

    public function test_sum_of_iterables(): void
    {
        $this->assertSame('0.00', Money::sum([]));
        $this->assertSame('1250.75', Money::sum(['1000.25', '200.25', 50.25]));
        $this->assertSame('0.00', Money::sum(['100.10', '-100.10']));

        $generator = (function () {
            yield '0.10';
            yield '0.20';
            yield '0.30';
        })();
        $this->assertSame('0.60', Money::sum($generator));
    }

    public function test_sub(): void
    {
        $this->assertSame('0.10', Money::sub('0.3', '0.2'));
        $this->assertSame('-249.50', Money::sub('1000.50', '1250'));
        $this->assertSame('1250.00', Money::sub('1250', null));
        $this->assertSame('0.00', Money::sub('-0.001', '0'));
    }

    public function test_mul(): void
    {
        $this->assertSame('3750.00', Money::mul('1250', 3));
        $this->assertSame('0.02', Money::mul('0.15', '0.1'));
        $this->assertSame('-12.35', Money::mul('-24.69', '0.5'));
        $this->assertSame('0.00', Money::mul('1000', 0));
    }

    public function test_div(): void
    {
        $this->assertSame('3.33', Money::div('10', '3'));
        $this->assertSame('-3.33', Money::div('-10', '3'));
        $this->assertSame('0.67', Money::div('2', '3'));
        $this->assertSame('416.67', Money::div('1250', 3));
    }

    public function test_div_by_zero_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Division by zero.');

        Money::div('10', '0.00');
    }

    public function test_div_by_null_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::div('10', null);
    }

    public function test_percent(): void
    {
        $this->assertSame('125.00', Money::percent('1000', '12.5'));
        $this->assertSame('50.00', Money::percent('333.33', '15'));
        $this->assertSame('-33.33', Money::percent('-100', '33.333'));
        $this->assertSame('0.00', Money::percent('1000', '0'));
        $this->assertSame('1000.00', Money::percent('1000', 100));
        $this->assertSame('250.00', Money::percent('12500', 2));
        $this->assertSame('0.01', Money::percent('0.10', '5'));
    }

    public function test_split_puts_remainder_on_last_part(): void
    {
        $this->assertSame(['333.33', '333.33', '333.34'], Money::split('1000', 3));
        $this->assertSame(['0.01', '0.01', '0.03'], Money::split('0.05', 3));
        $this->assertSame(['-33.33', '-33.33', '-33.34'], Money::split('-100', 3));
        $this->assertSame(['10.00'], Money::split('10', 1));
        $this->assertSame(['0.00', '0.00'], Money::split('0', 2));
        $this->assertSame(['2500.00', '2500.00', '2500.00', '2500.00'], Money::split('10000', 4));
    }

    /** @return array<string, array{string, int}> */
    public static function splitInvariantCases(): array
    {
        return [
            'thirds' => ['1000.00', 3],
            'sevenths' => ['12345.67', 7],
            'more parts than cents' => ['0.05', 12],
            'twenty four installments' => ['99999.99', 24],
            'negative' => ['-1000.01', 6],
        ];
    }

    #[DataProvider('splitInvariantCases')]
    public function test_split_parts_always_sum_to_total(string $total, int $parts): void
    {
        $amounts = Money::split($total, $parts);

        $this->assertCount($parts, $amounts);
        $this->assertSame(Money::of($total), Money::sum($amounts));
        foreach (array_slice($amounts, 0, -1) as $amount) {
            $this->assertSame($amounts[0], $amount);
        }
    }

    public function test_split_requires_at_least_one_part(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Parts must be at least 1.');

        Money::split('100', 0);
    }

    public function test_comparisons(): void
    {
        $this->assertSame(0, Money::compare('1.00', 1));
        $this->assertSame(1, Money::compare('1.01', '1'));
        $this->assertSame(-1, Money::compare('-1', '0'));
        // Comparison happens on rounded (2-decimal) values.
        $this->assertSame(0, Money::compare('1.004', '1.00'));

        $this->assertTrue(Money::eq('100', '100.00'));
        $this->assertFalse(Money::eq('100', '100.01'));
        $this->assertTrue(Money::gt('100.01', '100'));
        $this->assertFalse(Money::gt('100', '100'));
        $this->assertTrue(Money::gte('100', '100'));
        $this->assertFalse(Money::gte('99.99', '100'));
        $this->assertTrue(Money::lt('-0.01', '0'));
        $this->assertFalse(Money::lt('0', '0'));
        $this->assertTrue(Money::lte('0', '0'));
        $this->assertFalse(Money::lte('0.01', '0'));
    }

    public function test_sign_checks(): void
    {
        $this->assertTrue(Money::isZero('0'));
        $this->assertTrue(Money::isZero(null));
        $this->assertTrue(Money::isZero('-0.004'));
        $this->assertFalse(Money::isZero('0.01'));

        $this->assertTrue(Money::isPositive('0.01'));
        $this->assertFalse(Money::isPositive('0'));
        $this->assertFalse(Money::isPositive('-1'));

        $this->assertTrue(Money::isNegative('-0.005'));
        $this->assertFalse(Money::isNegative('0'));
        $this->assertFalse(Money::isNegative('0.01'));
    }

    public function test_max_min_abs_negate(): void
    {
        $this->assertSame('2.00', Money::max('1', '2'));
        $this->assertSame('2.00', Money::max('2', '2.00'));
        $this->assertSame('-1.00', Money::max('-1', '-5'));
        $this->assertSame('-1.00', Money::min('-1', '2'));
        $this->assertSame('1.00', Money::min('1.00', '1'));

        $this->assertSame('5.56', Money::abs('-5.555'));
        $this->assertSame('5.00', Money::abs('5'));
        $this->assertSame('0.00', Money::abs('-0.00'));

        $this->assertSame('-5.00', Money::negate('5'));
        $this->assertSame('5.00', Money::negate('-5'));
        $this->assertSame('0.00', Money::negate('0'));
        $this->assertSame('0.00', Money::negate('0.00'));
    }

    public function test_format(): void
    {
        $this->assertSame('BDT 1,250.50', Money::format('1250.5'));
        $this->assertSame('BDT 0.00', Money::format('0'));
        $this->assertSame('BDT 0.00', Money::format(null));
        $this->assertSame('BDT 1,000,000.00', Money::format(1000000));
        $this->assertSame('-BDT 1,234,567.89', Money::format('-1234567.891'));
        $this->assertSame('USD 1,000.00', Money::format('999.999', 'USD'));
        $this->assertSame('BDT 0.00', Money::format('-0.001'));
        $this->assertSame('BDT 9,999,999,999,999.99', Money::format('9999999999999.99'));
    }

    /** @return array<string, array{int|float|string}> */
    public static function invalidValues(): array
    {
        return [
            'scientific notation' => ['1e5'],
            'scientific notation with decimals' => ['1.5E+3'],
            'letters' => ['abc'],
            'thousand separators' => ['1,250.00'],
            'currency symbol' => ['৳100'],
            'currency code' => ['BDT 100'],
            'double dot' => ['1.2.3'],
            'only sign' => ['-'],
            'only dot' => ['.'],
            'hex' => ['0x1A'],
            'inner space' => ['12 50'],
            'infinity' => [INF],
            'negative infinity' => [-INF],
            'not a number' => [NAN],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(int|float|string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of($value);
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected_by_arithmetic(int|float|string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::add('1.00', $value);
    }
}
