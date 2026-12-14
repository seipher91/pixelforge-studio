<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\CreditTransaction;
use App\Models\WebhookEvent;
use App\Services\GenerationStateMachine;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_a_succeeded_event_records_the_exact_cost_and_charges_the_user(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user);

        $this->postWebhook(PixelforgeFixtures::event('evt_1', 'generation.succeeded', $this->remoteFor($generation, 'succeeded')))
            ->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('0.305510000', Money::picoToUsd((int) $generation->provider_cost_pico));
        $this->assertSame('0.381887500', Money::picoToUsd((int) $generation->charged_pico));
        $this->assertSame('2026-11-04 14:03:29', $generation->completed_at?->utc()->toDateTimeString());
        $this->assertNotNull($generation->image_url);
        $this->assertSame(Money::usdToPico('5.00') - (int) $generation->charged_pico, $user->balancePico());
    }

    public function test_the_same_event_delivered_twice_is_processed_and_charged_once(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user);
        $event = PixelforgeFixtures::event('evt_dup', 'generation.succeeded', $this->remoteFor($generation, 'succeeded'));

        $this->postWebhook($event)->assertNoContent();
        $this->postWebhook($event)->assertNoContent();

        $this->assertSame(1, WebhookEvent::where('event_id', 'evt_dup')->count());
        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', CreditTransactionType::Settle)->count());
        $this->assertSame(Money::usdToPico('5.00') - Money::usdToPico('0.3818875'), $user->balancePico());
    }

    public function test_two_different_success_events_for_one_generation_still_charge_once(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user);
        $remote = $this->remoteFor($generation, 'succeeded');

        $this->postWebhook(PixelforgeFixtures::event('evt_a', 'generation.succeeded', $remote))->assertNoContent();
        $this->postWebhook(PixelforgeFixtures::event('evt_b', 'generation.succeeded', $remote))->assertNoContent();

        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', CreditTransactionType::Settle)->count());
        $this->assertSame(Money::usdToPico('5.00') - Money::usdToPico('0.3818875'), $user->balancePico());
    }

    public function test_a_late_processing_event_never_moves_a_succeeded_generation_back(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance());

        $this->postWebhook(PixelforgeFixtures::event('evt_2', 'generation.succeeded', $this->remoteFor($generation, 'succeeded')));
        $this->postWebhook(PixelforgeFixtures::event('evt_1', 'generation.processing', $this->remoteFor($generation, 'processing')));

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertSame(2, WebhookEvent::whereNotNull('processed_at')->count());
    }

    public function test_a_late_failed_event_cannot_undo_a_success(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance());

        $this->postWebhook(PixelforgeFixtures::event('evt_ok', 'generation.succeeded', $this->remoteFor($generation, 'succeeded')));
        $this->postWebhook(PixelforgeFixtures::event('evt_ko', 'generation.failed', $this->remoteFor($generation, 'failed')));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertNull($generation->error_code);
    }

    public function test_a_failed_generation_costs_nothing_and_releases_the_hold(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user);
        $this->assertLessThan(Money::usdToPico('5.00'), $user->balancePico());

        $this->postWebhook(PixelforgeFixtures::event('evt_f', 'generation.failed', $this->remoteFor($generation, 'failed')));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->provider_cost_pico);
        $this->assertSame(0, $generation->charged_pico);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());
    }

    public function test_a_webhook_that_beats_the_post_response_is_matched_by_local_id(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        $this->assertNull($generation->pixelforge_id);

        // Pixelforge processes it before our POST returns.
        $remote = PixelforgeFixtures::generation('gen_EARLY', $generation->id, 'processing');
        $this->postWebhook(PixelforgeFixtures::event('evt_early', 'generation.processing', $remote))->assertNoContent();

        $generation->refresh();
        $this->assertSame('gen_EARLY', $generation->pixelforge_id);
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertSame(PixelforgeFixtures::rates(), $generation->rates);

        // The POST response finally arrives, still saying "queued": it must not move us back.
        app(GenerationStateMachine::class)->apply($generation, PixelforgeFixtures::generation('gen_EARLY', $generation->id, 'queued'));
        $this->assertSame(GenerationStatus::Processing, $generation->refresh()->status);
    }

    public function test_a_submit_job_retried_after_the_webhook_does_not_post_again(): void
    {
        Http::fake();
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        $remote = PixelforgeFixtures::generation('gen_EARLY', $generation->id, 'succeeded');
        $this->postWebhook(PixelforgeFixtures::event('evt_s', 'generation.succeeded', $remote));

        (new SubmitGeneration($generation->refresh()))->handle(app(PixelforgeClient::class), app(GenerationStateMachine::class));

        Http::assertNothingSent();
        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
    }

    public function test_an_event_for_an_unknown_generation_is_acknowledged_and_ignored(): void
    {
        $remote = PixelforgeFixtures::generation('gen_UNKNOWN', 'not-a-uuid', 'succeeded');

        $this->postWebhook(PixelforgeFixtures::event('evt_x', 'generation.succeeded', $remote))->assertNoContent();

        $this->assertNotNull(WebhookEvent::sole()->processed_at);
    }

    public function test_an_event_about_something_other_than_a_generation_is_acknowledged(): void
    {
        $event = [
            'id' => 'evt_test',
            'object' => 'event',
            'type' => 'ping',
            'created_at' => '2026-11-04T14:03:29Z',
            'data' => ['object' => ['id' => 'whk_123', 'object' => 'webhook_endpoint']],
        ];

        $this->postWebhook($event)->assertNoContent();

        $this->assertNotNull(WebhookEvent::sole()->processed_at);
    }

    public function test_a_redelivered_event_that_was_never_processed_gets_processed(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance());
        $event = PixelforgeFixtures::event('evt_lost', 'generation.succeeded', $this->remoteFor($generation, 'succeeded'));

        // Stored, but its job never ran (e.g. the queue was down).
        WebhookEvent::create(['event_id' => 'evt_lost', 'type' => 'generation.succeeded', 'payload' => $event]);

        $this->postWebhook($event)->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertNotNull(WebhookEvent::sole()->processed_at);
    }
}
