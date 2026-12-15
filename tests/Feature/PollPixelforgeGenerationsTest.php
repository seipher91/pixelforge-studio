<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Services\GenerationStateMachine;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PollPixelforgeGenerationsTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_it_finishes_generations_whose_webhooks_never_arrived(): void
    {
        $user = $this->userWithBalance('5.00');
        $stale = $this->heldGeneration($user, attributes: ['updated_at' => now()->subMinutes(5)]);
        $fresh = $this->heldGeneration($user);

        Http::fake(["pixelforge.test/v1/generations/{$stale->pixelforge_id}" => Http::response($this->remoteFor($stale, 'succeeded'))]);

        $this->artisan('pixelforge:poll')->assertSuccessful();

        $this->assertSame(GenerationStatus::Succeeded, $stale->refresh()->status);
        $this->assertSame(Money::usdToPico('0.3818875'), $stale->charged_pico);
        $this->assertSame(GenerationStatus::Queued, $fresh->refresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), $stale->pixelforge_id));
    }

    public function test_polling_after_the_webhook_already_won_changes_nothing(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user);
        $this->postWebhook(PixelforgeFixtures::event('evt_1', 'generation.succeeded', $this->remoteFor($generation, 'succeeded')));
        $balanceAfterWebhook = $user->balancePico();

        // Force it back into the poller's view as if it were still in flight on a stale read.
        Http::fake(['pixelforge.test/v1/generations/*' => Http::response($this->remoteFor($generation, 'succeeded'))]);
        app(GenerationStateMachine::class)->apply($generation, $this->remoteFor($generation, 'succeeded'));

        $this->assertSame($balanceAfterWebhook, $user->balancePico());
    }

    public function test_one_failing_lookup_does_not_stop_the_others(): void
    {
        $user = $this->userWithBalance('5.00');
        $broken = $this->heldGeneration($user, attributes: ['updated_at' => now()->subMinutes(5)]);
        $healthy = $this->heldGeneration($user, attributes: ['updated_at' => now()->subMinutes(4)]);

        Http::fake([
            "pixelforge.test/v1/generations/{$broken->pixelforge_id}" => Http::response([], 500),
            "pixelforge.test/v1/generations/{$healthy->pixelforge_id}" => Http::response($this->remoteFor($healthy, 'processing')),
        ]);

        $this->artisan('pixelforge:poll')->assertSuccessful();

        $this->assertSame(GenerationStatus::Queued, $broken->refresh()->status);
        $this->assertSame(GenerationStatus::Processing, $healthy->refresh()->status);
    }

    public function test_an_unexpected_payload_does_not_stop_the_others(): void
    {
        $user = $this->userWithBalance('5.00');
        $broken = $this->heldGeneration($user, attributes: ['updated_at' => now()->subMinutes(5)]);
        $healthy = $this->heldGeneration($user, attributes: ['updated_at' => now()->subMinutes(4)]);

        Http::fake([
            "pixelforge.test/v1/generations/{$broken->pixelforge_id}" => Http::response($this->remoteFor($broken, 'canceled')),
            "pixelforge.test/v1/generations/{$healthy->pixelforge_id}" => Http::response($this->remoteFor($healthy, 'succeeded')),
        ]);

        $this->artisan('pixelforge:poll')->assertSuccessful();

        $this->assertSame(GenerationStatus::Queued, $broken->refresh()->status);
        $this->assertSame(GenerationStatus::Succeeded, $healthy->refresh()->status);
    }
}
