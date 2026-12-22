<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Converts between decimal strings used by the API ("12.50") and the integer
 * minor units (1250) stored in the database. Integers keep every sum exact.
 */
final class Money
{
    public static function toMinor(string|int|float $amount): int
    {
        $value = trim((string) $amount);

        // Also reads the other spellings the "decimal" validation rule accepts: ".5", "5.", "+5" and "-0".
        if (! is_numeric($value) || ! preg_match('/^(?:\+|-(?=[0.]+$))?(\d*)\.?(\d{0,2})$/', $value, $m)) {
            throw new InvalidArgumentException("Invalid amount [{$value}]: expected a non-negative number with up to 2 decimals.");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2], 2, '0');
    }

    public static function format(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return sprintf('%s%d.%02d', $sign, intdiv($minor, 100), $minor % 100);
    }
}
