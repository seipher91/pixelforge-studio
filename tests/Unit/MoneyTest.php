<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_parses_exact_usd_strings_into_picodollars(): void
    {
        $this->assertSame(373_875_000_000, Money::usdToPico('0.373875000'));
        $this->assertSame(12_500_000_000_000, Money::usdToPico('12.50'));
        $this->assertSame(5_000_000_000_000, Money::usdToPico('5'));
        $this->assertSame(1, Money::usdToPico('0.000000000001'));
    }

    public function test_it_rejects_anything_that_is_not_an_exact_decimal(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::usdToPico('1e-3');
    }

    public function test_a_rate_per_million_tokens_becomes_an_integer_price_per_token(): void
    {
        $this->assertSame(5_000_000, Money::ratePerTokenInPico('5.00'));
        $this->assertSame(12_500_000, Money::ratePerTokenInPico('12.50'));
        $this->assertSame(10_000, Money::ratePerTokenInPico('0.01'));
    }

    public function test_it_formats_picodollars_without_rounding(): void
    {
        $this->assertSame('0.373875000', Money::picoToUsd(373_875_000_000));
        $this->assertSame('0.467343', Money::picoToUsd(467_343_750_000, 6));
        $this->assertSame('-0.050000000', Money::picoToUsd(-50_000_000_000));
        $this->assertSame('5', Money::picoToUsd(5_000_000_000_000, 0));
    }
}
