<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Amounts are integer picodollars: 1 USD = 10^12 pico.
 *
 * Pixelforge rates are USD per 1M tokens with two decimals, so one token costs
 * rate x 10^6 pico, always a whole number. Every cost is therefore an exact
 * integer, the +25% markup divides exactly, and costs compare to the nanodollar
 * with the 9-decimal strings returned by /v1/usage. Floats never touch money.
 */
final class Money
{
    public const int PICO_PER_USD = 1_000_000_000_000;

    private const int DECIMALS = 12;

    /**
     * Parse an exact decimal USD string ("0.373875000", "12.50") into picodollars.
     */
    public static function usdToPico(string $usd): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,'.self::DECIMALS.'}))?$/', $usd, $matches)) {
            throw new InvalidArgumentException("Not an exact USD amount: [{$usd}].");
        }

        $fraction = str_pad($matches[2] ?? '', self::DECIMALS, '0');

        return (int) $matches[1] * self::PICO_PER_USD + (int) $fraction;
    }

    /**
     * Turn a "USD per 1M tokens" rate into the picodollar price of a single token.
     */
    public static function ratePerTokenInPico(string $usdPerMillionTokens): int
    {
        $picoPerMillionTokens = self::usdToPico($usdPerMillionTokens);

        if ($picoPerMillionTokens % 1_000_000 !== 0) {
            throw new InvalidArgumentException("Rate [{$usdPerMillionTokens}] has more precision than a picodollar per token.");
        }

        return intdiv($picoPerMillionTokens, 1_000_000);
    }

    /**
     * Format picodollars as an exact USD decimal string, truncating below $decimals.
     */
    public static function picoToUsd(int $pico, int $decimals = 9): string
    {
        $sign = $pico < 0 ? '-' : '';
        $pico = abs($pico);

        $whole = intdiv($pico, self::PICO_PER_USD);
        $fraction = str_pad((string) ($pico % self::PICO_PER_USD), self::DECIMALS, '0', STR_PAD_LEFT);

        return $sign.$whole.($decimals > 0 ? '.'.substr($fraction, 0, $decimals) : '');
    }
}
