<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessPixelforgeEvent;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pixelforge needs a 2xx within 10 seconds, so this only records the event and
 * queues the real work. The signature has already been checked by middleware.
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $payload = $request->json()->all();

        if (! is_string($payload['id'] ?? null) || ! is_string($payload['type'] ?? null)) {
            abort(400, 'Not a Pixelforge event.');
        }

        // The unique event_id makes a redelivered event resolve to the row we already have.
        $event = WebhookEvent::createOrFirst(['event_id' => $payload['id']], [
            'type' => $payload['type'],
            'pixelforge_generation_id' => $payload['data']['object']['id'] ?? null,
            'payload' => $payload,
        ]);

        // A redelivery of an event we never finished (e.g. the queue was down) gets another
        // chance; the job itself skips events that are already processed.
        if ($event->wasRecentlyCreated || ! $event->isProcessed()) {
            ProcessPixelforgeEvent::dispatch($event);
        }

        return response()->noContent();
    }
}
