<?php

namespace Tests\Support;

use App\Models\Generation;
use App\Models\User;
use App\Services\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

trait InteractsWithPixelforge
{
    protected function userWithBalance(string $usd = '5.00'): User
    {
        $user = User::factory()->create();
        app(CreditLedger::class)->topUp($user, Money::usdToPico($usd));

        return $user;
    }

    /**
     * A generation as StartGeneration leaves it: stored, with its maximum held.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function heldGeneration(User $user, bool $queued = true, array $attributes = []): Generation
    {
        $factory = Generation::factory()->for($user);
        $generation = ($queued ? $factory->queued() : $factory)->create($attributes);

        app(CreditLedger::class)->hold($generation);

        return $generation;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return TestResponse<Response>
     */
    protected function postWebhook(array $event, ?int $timestamp = null, string $secret = PixelforgeFixtures::WEBHOOK_SECRET, ?string $rawBody = null): TestResponse
    {
        $body = $rawBody ?? json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp ??= now()->getTimestamp();

        return $this->call('POST', route('webhooks.pixelforge'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => PixelforgeFixtures::signature($body, $timestamp, $secret),
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'] ?? '',
        ], content: $body);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function remoteFor(Generation $generation, string $status, array $overrides = []): array
    {
        return PixelforgeFixtures::generation(
            $generation->pixelforge_id ?? 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            $generation->id,
            $status,
            $overrides,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function pixelforgeError(string $code, string $message = 'Something happened.'): array
    {
        return ['error' => ['type' => 'api_error', 'code' => $code, 'message' => $message]];
    }
}
