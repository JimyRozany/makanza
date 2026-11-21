<?php

namespace App\Support;

/** Integer decimal helpers: money is never handled as a PHP float. */
final class Money
{
    public static function toMinor(string|int|float|null $value, int $scale = 3): int
    {
        if ($value === null) {
            return 0;
        }

        $string = trim((string) $value);
        $negative = str_starts_with($string, '-');
        $string = ltrim($string, '+-');
        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');
        $whole = preg_replace('/\D/', '', $whole) ?: '0';
        $fraction = substr(str_pad((string) preg_replace('/\D/', '', $fraction), $scale, '0'), 0, $scale);
        $minor = (int) $whole * (10 ** $scale) + (int) $fraction;

        return $negative ? -$minor : $minor;
    }

    public static function fromMinor(int $minor, int $scale = 3): string
    {
        $negative = $minor < 0;
        $minor = abs($minor);
        $factor = 10 ** $scale;
        $whole = intdiv($minor, $factor);
        $fraction = str_pad((string) ($minor % $factor), $scale, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    /** Percent value (e.g. "5.5") of an amount in minor units, rounded half up. */
    public static function percentOf(int $minor, string|int|float $percent): int
    {
        $percentMinor = self::toMinor($percent, 3);
        $thousands = intdiv($minor, 1000);
        $remainder = $minor % 1000;
        $base = intdiv($thousands * $percentMinor, 100);
        $remainderTotal = (($thousands * $percentMinor) % 100) * 1000 + $remainder * $percentMinor;

        return $base + intdiv($remainderTotal + 50000, 100000);
    }
}
