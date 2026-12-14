<?php

namespace App\Services\Billing;

use App\Services\Pixelforge\Pricing;
use App\Support\Money;
use Illuminate\Container\Attributes\Config;
use LogicException;

class CostCalculator
{
    public const array TOKEN_TYPES = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    public function __construct(
        #[Config('pixelforge.markup_percent')] private readonly int $markupPercent,
    ) {}

    /**
     * What Pixelforge bills for a finished generation: each token type times its rate.
     *
     * @param  array<string, int>  $usage
     * @param  array<string, string>  $rates
     */
    public function providerCost(array $usage, array $rates): int
    {
        $cost = 0;

        foreach (self::TOKEN_TYPES as $type) {
            $cost += (int) $usage[$type] * Money::ratePerTokenInPico($rates[$type]);
        }

        return $cost;
    }

    /**
     * What the user pays: the provider cost plus our markup.
     *
     * Rates have two decimals, so every cost is a multiple of 10^4 pico and the
     * markup is an exact integer. If that ever stops being true we'd rather fail
     * loudly than round someone's money.
     */
    public function charge(int $providerCostPico): int
    {
        $marked = $providerCostPico * (100 + $this->markupPercent);

        if ($marked % 100 !== 0) {
            throw new LogicException("Markup on {$providerCostPico} pico is not a whole picodollar.");
        }

        return intdiv($marked, 100);
    }

    public function estimate(Pricing $pricing, string $prompt, string $size, string $quality, int $referenceImageCount): CostEstimate
    {
        [$minTextTokens, $maxTextTokens] = $this->textTokenRange($pricing, $prompt);
        $imageTokens = $referenceImageCount * $pricing->tokensPerReferenceImage;
        $outputTokens = $pricing->outputTokens[$quality][$size];
        $reasoning = $pricing->reasoningTokens[$quality];

        $min = $this->providerCost([
            'input_text_tokens' => $minTextTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoning['min'],
        ], $pricing->rates);

        $max = $this->providerCost([
            'input_text_tokens' => $maxTextTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoning['max'],
        ], $pricing->rates);

        return new CostEstimate($min, $max, $this->charge($min), $this->charge($max));
    }

    /**
     * About one token per 4 Unicode characters, and the real count lands within
     * 15% of that either way: floor the low end, ceil the high end.
     *
     * @return array{int, int}
     */
    private function textTokenRange(Pricing $pricing, string $prompt): array
    {
        $characters = mb_strlen($prompt);
        $estimated = intdiv($characters + $pricing->charactersPerTextToken - 1, $pricing->charactersPerTextToken);
        $variance = $pricing->textTokenVarianceBasisPoints;

        return [
            intdiv($estimated * (10_000 - $variance), 10_000),
            intdiv($estimated * (10_000 + $variance) + 9_999, 10_000),
        ];
    }
}
