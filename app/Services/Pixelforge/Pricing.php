<?php

namespace App\Services\Pixelforge;

/**
 * The GET /v1/pricing response: current rates plus the rules for counting tokens.
 */
final readonly class Pricing
{
    /**
     * @param  array<string, string>  $rates  USD per 1M tokens, keyed by token type
     * @param  array<string, array<string, int>>  $outputTokens  quality => size => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  quality => range
     */
    public function __construct(
        public array $rates,
        public int $charactersPerTextToken,
        public int $textTokenVarianceBasisPoints,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response): self
    {
        $tokens = $response['tokens'];

        return new self(
            rates: $response['rates'],
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            // 0.15 arrives as a JSON number; as basis points (1500) all later maths stays integer.
            textTokenVarianceBasisPoints: (int) round($tokens['text_token_variance'] * 10_000),
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningTokens: $tokens['reasoning'],
        );
    }

    /**
     * @return list<string>
     */
    public function qualities(): array
    {
        return array_keys($this->outputTokens);
    }

    /**
     * @return list<string>
     */
    public function sizes(): array
    {
        return array_keys(reset($this->outputTokens) ?: []);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rates' => $this->rates,
            'charactersPerTextToken' => $this->charactersPerTextToken,
            'textTokenVarianceBasisPoints' => $this->textTokenVarianceBasisPoints,
            'tokensPerReferenceImage' => $this->tokensPerReferenceImage,
            'outputTokens' => $this->outputTokens,
            'reasoningTokens' => $this->reasoningTokens,
        ];
    }
}
