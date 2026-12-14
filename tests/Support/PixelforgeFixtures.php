<?php

namespace Tests\Support;

/**
 * Pixelforge responses shaped exactly like the API reference.
 */
class PixelforgeFixtures
{
    public const string WEBHOOK_SECRET = 'whsec_test_dummy';

    /**
     * @return array<string, mixed>
     */
    public static function pricing(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => self::rates(),
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function rates(): array
    {
        return [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ];
    }

    /**
     * The succeeded example from the docs: costs 0.305510000 USD at the rates above.
     *
     * @return array<string, int>
     */
    public static function usage(): array
    {
        return [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function generation(string $id, string $localId, string $status = 'queued', array $overrides = []): array
    {
        $finished = in_array($status, ['succeeded', 'failed'], true);

        return array_merge([
            'id' => $id,
            'object' => 'generation',
            'status' => $status,
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => ['local_id' => $localId],
            'image_url' => $status === 'succeeded' ? "https://pixelforge.test/images/{$id}.png?signature=abc" : null,
            'image_url_expires_at' => $status === 'succeeded' ? '2026-11-05T14:03:29Z' : null,
            'usage' => $status === 'succeeded' ? self::usage() : null,
            'rates' => self::rates(),
            'error' => $status === 'failed'
                ? ['code' => 'generation_failed', 'message' => 'The model could not produce an image for this prompt.']
                : null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => $status === 'queued' ? null : '2026-11-04T14:03:13Z',
            'completed_at' => $finished ? '2026-11-04T14:03:29Z' : null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $generation
     * @return array<string, mixed>
     */
    public static function event(string $eventId, string $type, array $generation): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-11-04T14:03:29Z',
            'data' => ['object' => $generation],
        ];
    }

    public static function signature(string $rawBody, int $timestamp, string $secret = self::WEBHOOK_SECRET): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
    }
}
