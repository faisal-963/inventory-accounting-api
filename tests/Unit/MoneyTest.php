<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Money converts between API decimal strings ("12.50") and the integer minor
 * units (1250 cents) stored in the database. Integer cents keep sums exact.
 */
class MoneyTest extends TestCase
{
    public static function validAmounts(): array
    {
        return [
            'zero' => ['0', 0],
            'whole number' => ['12', 1200],
            'one decimal means tens of cents' => ['12.5', 1250],
            'two decimals' => ['12.50', 1250],
            'cents only' => ['0.05', 5],
            'surrounding spaces are ignored' => [' 3.10 ', 310],
            'large amount' => ['1234567.89', 123456789],
            'integer input' => [12, 1200],
            'float input' => [12.5, 1250],
            'leading dot, accepted by the decimal rule' => ['.5', 50],
            'trailing dot, accepted by the decimal rule' => ['5.', 500],
        ];
    }

    #[Test]
    #[DataProvider('validAmounts')]
    public function to_minor_converts_a_decimal_amount_to_cents(string|int|float $amount, int $expectedCents): void
    {
        $this->assertSame($expectedCents, Money::toMinor($amount));
    }

    public static function invalidAmounts(): array
    {
        return [
            'three decimals' => ['1.234'],
            'negative' => ['-1'],
            'empty string' => [''],
            'not a number' => ['abc'],
            'comma as decimal separator' => ['1,50'],
            'thousands separator' => ['1,000.00'],
        ];
    }

    #[Test]
    #[DataProvider('invalidAmounts')]
    public function to_minor_rejects_invalid_amounts(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toMinor($amount);
    }

    public static function formattedAmounts(): array
    {
        return [
            'zero' => [0, '0.00'],
            'single cent' => [5, '0.05'],
            'whole amount' => [8500, '85.00'],
            'amount with cents' => [1250, '12.50'],
            'large amount' => [123456789, '1234567.89'],
            'negative amount' => [-1250, '-12.50'],
            'negative cents only' => [-5, '-0.05'],
        ];
    }

    #[Test]
    #[DataProvider('formattedAmounts')]
    public function format_turns_cents_into_a_two_decimal_string(int $cents, string $expected): void
    {
        $this->assertSame($expected, Money::format($cents));
    }

    #[Test]
    public function to_minor_and_format_round_trip(): void
    {
        foreach (['0.00', '0.01', '12.50', '99.99', '1000.00'] as $amount) {
            $this->assertSame($amount, Money::format(Money::toMinor($amount)));
        }
    }
}
