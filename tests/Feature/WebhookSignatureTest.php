<?php

namespace Tests\Feature;

use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function pingEvent(): array
    {
        return ['id' => 'evt_ping_1', 'object' => 'event', 'type' => 'ping', 'created_at' => '2026-11-04T14:03:29Z', 'data' => []];
    }

    public function test_a_correctly_signed_event_is_accepted(): void
    {
        $this->postWebhook($this->pingEvent())->assertNoContent();

        $this->assertDatabaseHas('webhook_events', ['event_id' => 'evt_ping_1', 'type' => 'ping']);
        $this->assertNotNull(WebhookEvent::sole()->processed_at);
    }

    public function test_a_tampered_body_is_rejected(): void
    {
        $event = $this->pingEvent();
        $signedBody = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();

        $this->call('POST', route('webhooks.pixelforge'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => PixelforgeFixtures::signature($signedBody, $timestamp),
        ], content: str_replace('ping', 'generation.succeeded', $signedBody))->assertBadRequest();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_signature_made_with_another_secret_is_rejected(): void
    {
        $this->postWebhook($this->pingEvent(), secret: 'whsec_someone_else')->assertBadRequest();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_stale_timestamp_is_rejected_even_with_a_valid_signature(): void
    {
        $this->postWebhook($this->pingEvent(), timestamp: now()->subSeconds(301)->getTimestamp())->assertBadRequest();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_timestamp_within_the_tolerance_is_accepted(): void
    {
        $this->postWebhook($this->pingEvent(), timestamp: now()->subSeconds(299)->getTimestamp())->assertNoContent();
    }

    public function test_a_missing_signature_header_is_rejected(): void
    {
        $this->postJson(route('webhooks.pixelforge'), $this->pingEvent())->assertBadRequest();
    }

    public function test_every_request_is_refused_when_no_secret_is_configured(): void
    {
        config(['pixelforge.webhook_secret' => '']);

        // Signed with the empty secret: exactly what an attacker could compute.
        $this->postWebhook($this->pingEvent(), secret: '')->assertServerError();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_the_endpoint_needs_no_csrf_token_or_session(): void
    {
        $this->postWebhook($this->pingEvent())
            ->assertNoContent()
            ->assertCookieMissing('laravel_session');
    }
}
