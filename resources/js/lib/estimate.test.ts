import { describe, expect, it } from 'vite-plus/test';
import { estimateCharge } from '@/lib/estimate';
import { exactUsd, formatUsd } from '@/lib/money';
import type { Pricing } from '@/types/pixelforge';

// Same numbers as tests/Unit/CostCalculatorTest.php: the two estimates must agree.
const pricing: Pricing = {
    rates: {
        input_text_tokens: '5.00',
        input_image_tokens: '10.00',
        output_tokens: '40.00',
        reasoning_tokens: '12.50',
    },
    charactersPerTextToken: 4,
    textTokenVarianceBasisPoints: 1500,
    tokensPerReferenceImage: 765,
    outputTokens: {
        low: { '1024x1024': 280, '1536x1024': 420, '1024x1536': 420 },
        medium: { '1024x1024': 1100, '1536x1024': 1650, '1024x1536': 1650 },
        high: { '1024x1024': 4300, '1536x1024': 6450, '1024x1536': 6450 },
    },
    reasoningTokens: {
        low: { min: 0, max: 500 },
        medium: { min: 200, max: 2000 },
        high: { min: 1000, max: 8000 },
    },
};

describe('estimateCharge', () => {
    it('reproduces the worked example from the Pixelforge docs, plus 25%', () => {
        const estimate = estimateCharge(
            pricing,
            25,
            'a'.repeat(400),
            '1536x1024',
            'high',
            2,
        );

        // 0.373875000 provider cost x 1.25
        expect(exactUsd(estimate.maxChargePico)).toBe('0.467343750 USD');
        // 0.286225000 provider cost x 1.25
        expect(exactUsd(estimate.minChargePico)).toBe('0.357781250 USD');
        expect(estimate.tokens.input_text_tokens).toEqual({
            min: 85,
            max: 115,
        });
    });

    it('counts Unicode characters, not bytes', () => {
        const estimate = estimateCharge(
            pricing,
            25,
            'é'.repeat(10),
            '1024x1024',
            'low',
            0,
        );

        expect(estimate.tokens.input_text_tokens).toEqual({ min: 2, max: 4 });
    });
});

describe('formatUsd', () => {
    it('rounds half up only for display', () => {
        expect(formatUsd(467_343_750_000n)).toBe('$0.467344');
        expect(formatUsd('-50000000000')).toBe('-$0.050000');
    });
});
