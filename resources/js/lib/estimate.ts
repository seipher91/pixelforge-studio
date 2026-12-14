import { usdToPico } from '@/lib/money';
import type { Pricing, TokenType } from '@/types/pixelforge';

// Mirrors App\Services\Billing\CostCalculator::estimate() so the estimate updates
// as the user types. The server recomputes it on submit and its numbers are the
// ones stored and held, so the two must stay in step.

export type TokenRange = Record<TokenType, { min: number; max: number }>;

export type Estimate = {
    tokens: TokenRange;
    minChargePico: bigint;
    maxChargePico: bigint;
};

function ratePerTokenInPico(usdPerMillionTokens: string): bigint {
    return usdToPico(usdPerMillionTokens) / 1_000_000n;
}

function cost(pricing: Pricing, tokens: Record<TokenType, number>): bigint {
    return (Object.keys(tokens) as TokenType[]).reduce(
        (total, type) =>
            total +
            BigInt(tokens[type]) * ratePerTokenInPico(pricing.rates[type]),
        0n,
    );
}

function withMarkup(providerCostPico: bigint, markupPercent: number): bigint {
    return (providerCostPico * BigInt(100 + markupPercent)) / 100n;
}

export function estimateCharge(
    pricing: Pricing,
    markupPercent: number,
    prompt: string,
    size: string,
    quality: string,
    referenceImageCount: number,
): Estimate {
    // Unicode code points, like PHP's mb_strlen (not UTF-16 units, not bytes).
    const characters = Array.from(prompt).length;
    const perToken = pricing.charactersPerTextToken;
    const estimatedText = Math.ceil(characters / perToken);
    const variance = pricing.textTokenVarianceBasisPoints;

    const tokens: TokenRange = {
        input_text_tokens: {
            min: Math.floor((estimatedText * (10_000 - variance)) / 10_000),
            max: Math.ceil((estimatedText * (10_000 + variance)) / 10_000),
        },
        input_image_tokens: {
            min: referenceImageCount * pricing.tokensPerReferenceImage,
            max: referenceImageCount * pricing.tokensPerReferenceImage,
        },
        output_tokens: {
            min: pricing.outputTokens[quality][size],
            max: pricing.outputTokens[quality][size],
        },
        reasoning_tokens: pricing.reasoningTokens[quality],
    };

    const pick = (bound: 'min' | 'max') =>
        Object.fromEntries(
            Object.entries(tokens).map(([type, range]) => [type, range[bound]]),
        ) as Record<TokenType, number>;

    return {
        tokens,
        minChargePico: withMarkup(cost(pricing, pick('min')), markupPercent),
        maxChargePico: withMarkup(cost(pricing, pick('max')), markupPercent),
    };
}
