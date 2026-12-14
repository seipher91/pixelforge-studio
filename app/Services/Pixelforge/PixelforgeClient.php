<?php

namespace App\Services\Pixelforge;

use App\Exceptions\PixelforgeUnavailableException;
use App\Models\Generation;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    /**
     * Current rates and token rules. Cached briefly; never hardcoded.
     *
     * @throws PixelforgeUnavailableException
     */
    public function pricing(): Pricing
    {
        try {
            $response = Cache::remember(
                'pixelforge.pricing',
                config()->integer('pixelforge.pricing_cache_seconds'),
                fn (): array => $this->request()->get('pricing')->throw()->json(),
            );
        } catch (ConnectionException|RequestException $exception) {
            throw new PixelforgeUnavailableException('Could not load Pixelforge pricing.', previous: $exception);
        }

        return Pricing::fromResponse($response);
    }

    /**
     * Returns the raw response: the caller decides what each status means.
     * The body is built only from stored columns, so a retry with the same
     * Idempotency-Key always sends identical parameters.
     *
     * @throws ConnectionException
     */
    public function createGeneration(Generation $generation): Response
    {
        $payload = [
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            // Lets us match a webhook that arrives before this request returns.
            'metadata' => ['local_id' => $generation->id],
        ];

        if ($generation->reference_images !== []) {
            $payload['reference_images'] = $generation->reference_images;
        }

        return $this->request()
            ->withHeader('Idempotency-Key', $generation->id)
            ->post('generations', $payload);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException|RequestException
     */
    public function retrieveGeneration(string $pixelforgeId): array
    {
        return $this->request()->get("generations/{$pixelforgeId}")->throw()->json();
    }

    /**
     * What Pixelforge billed this API key per UTC day (by completion date).
     *
     * @return array{
     *     data: list<array{date: string, generations: int, input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, cost_usd: string}>,
     *     total: array<string, int|string>,
     * }
     *
     * @throws ConnectionException|RequestException
     */
    public function usage(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return $this->request()->get('usage', [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ])->throw()->json();
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config()->string('pixelforge.base_url'))
            ->withToken((string) config('pixelforge.api_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(config()->integer('pixelforge.timeout_seconds'));
    }
}
