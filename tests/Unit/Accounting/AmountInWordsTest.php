<?php

namespace Tests\Unit\Accounting;

use App\Support\AmountInWords;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AmountInWordsTest extends TestCase
{
    /** @return array<string, array{0: int|float|string|null, 1: string}> */
    public static function amounts(): array
    {
        return [
            'zero' => ['0', 'Taka Zero Only'],
            'null' => [null, 'Taka Zero Only'],
            'one' => ['1', 'Taka One Only'],
            'teen' => ['15', 'Taka Fifteen Only'],
            'tens' => ['40', 'Taka Forty Only'],
            'tens and ones' => ['99', 'Taka Ninety Nine Only'],
            'hundred' => ['100', 'Taka One Hundred Only'],
            'hundred and ones' => ['105', 'Taka One Hundred Five Only'],
            'thousands with paisa' => ['1250.50', 'Taka One Thousand Two Hundred Fifty and Fifty Paisa Only'],
            'integer input' => [2500, 'Taka Two Thousand Five Hundred Only'],
            'one lakh' => ['100000', 'Taka One Lakh Only'],
            'lakh thousand hundred paisa' => ['120500.50', 'Taka One Lakh Twenty Thousand Five Hundred and Fifty Paisa Only'],
            'ninety nine lakh' => ['9999999', 'Taka Ninety Nine Lakh Ninety Nine Thousand Nine Hundred Ninety Nine Only'],
            'one crore' => ['10000000', 'Taka One Crore Only'],
            'crore lakh thousand' => ['12345678.90', 'Taka One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight and Ninety Paisa Only'],
            'thousand crore' => ['10000000000', 'Taka One Thousand Crore Only'],
            'lakh crore' => ['1000000000000', 'Taka One Lakh Crore Only'],
            'paisa only' => ['0.50', 'Taka Zero and Fifty Paisa Only'],
            'single paisa digit' => ['0.05', 'Taka Zero and Five Paisa Only'],
            'rounded half away from zero' => ['99.995', 'Taka One Hundred Only'],
            'negative' => ['-500', 'Minus Taka Five Hundred Only'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_it_spells_amounts_in_the_bangladeshi_system(int|float|string|null $amount, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::bdt($amount));
    }

    public function test_integer_spells_digit_strings_and_rejects_anything_else(): void
    {
        $this->assertSame('Seven', AmountInWords::integer('007'));
        $this->assertSame('Zero', AmountInWords::integer('000'));
        $this->assertSame('Two Crore Five Lakh', AmountInWords::integer('20500000'));

        $this->expectException(InvalidArgumentException::class);
        AmountInWords::integer('12.5');
    }
}
