<?php

namespace Tests\Unit;

use App\Services\Billing\CostCalculator;
use App\Services\Pixelforge\Pricing;
use App\Support\Money;
use LogicException;
use PHPUnit\Framework\TestCase;
use Tests\Support\PixelforgeFixtures;

class CostCalculatorTest extends TestCase
{
    private CostCalculator $calculator;

    private Pricing $pricing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new CostCalculator(markupPercent: 25);
        $this->pricing = Pricing::fromResponse(PixelforgeFixtures::pricing());
    }

    public function test_it_reproduces_the_worked_example_from_the_docs(): void
    {
        $cost = $this->calculator->providerCost([
            'input_text_tokens' => 115,
            'input_image_tokens' => 1530,
            'output_tokens' => 6450,
            'reasoning_tokens' => 8000,
        ], PixelforgeFixtures::rates());

        $this->assertSame('0.373875000', Money::picoToUsd($cost));
    }

    public function test_the_maximum_estimate_matches_the_worked_example(): void
    {
        $estimate = $this->calculator->estimate(
            $this->pricing,
            prompt: str_repeat('a', 400),
            size: '1536x1024',
            quality: 'high',
            referenceImageCount: 2,
        );

        $this->assertSame('0.373875000', Money::picoToUsd($estimate->maxProviderCostPico));
        $this->assertSame('0.467343750', Money::picoToUsd($estimate->maxChargePico));
        // 85 text tokens and 1,000 reasoning tokens at the low end.
        $this->assertSame('0.286225000', Money::picoToUsd($estimate->minProviderCostPico));
    }

    public function test_it_reproduces_the_usage_report_example_from_the_docs(): void
    {
        $cost = $this->calculator->providerCost([
            'input_text_tokens' => 41,
            'input_image_tokens' => 0,
            'output_tokens' => 3300,
            'reasoning_tokens' => 2950,
        ], PixelforgeFixtures::rates());

        $this->assertSame('0.169080000', Money::picoToUsd($cost));
    }

    public function test_the_markup_is_exactly_twenty_five_percent(): void
    {
        $cost = $this->calculator->providerCost(PixelforgeFixtures::usage(), PixelforgeFixtures::rates());

        $this->assertSame('0.305510000', Money::picoToUsd($cost));
        $this->assertSame('0.381887500', Money::picoToUsd($this->calculator->charge($cost)));
        $this->assertSame($cost * 5, $this->calculator->charge($cost) * 4);
    }

    public function test_a_zero_cost_is_charged_nothing(): void
    {
        $this->assertSame(0, $this->calculator->charge(0));
    }

    public function test_it_refuses_to_round_a_markup_that_is_not_exact(): void
    {
        $this->expectException(LogicException::class);

        $this->calculator->charge(1);
    }

    public function test_text_tokens_count_unicode_characters_not_bytes(): void
    {
        // 10 characters (20 bytes) -> ceil(10 / 4) = 3 tokens, so 2 to 4 with the 15% variance.
        $estimate = $this->calculator->estimate($this->pricing, str_repeat('é', 10), '1024x1024', 'low', 0);

        $outputCost = 280 * 40_000_000;
        $this->assertSame($outputCost + 2 * 5_000_000, $estimate->minProviderCostPico);
        $this->assertSame($outputCost + 4 * 5_000_000 + 500 * 12_500_000, $estimate->maxProviderCostPico);
    }
}
