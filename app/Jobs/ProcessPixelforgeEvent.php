<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\GenerationStateMachine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Applies a stored webhook event. Runs at most once per event: the event row is
 * locked and marked processed in the same transaction as the generation update.
 */
class ProcessPixelforgeEvent implements ShouldQueue
{
    use Queueable;

    public function __construct(public WebhookEvent $event) {}

    public function handle(GenerationStateMachine $stateMachine): void
    {
        DB::transaction(function () use ($stateMachine): void {
            $event = WebhookEvent::query()->lockForUpdate()->findOrFail($this->event->id);

            if ($event->isProcessed()) {
                return;
            }

            $remote = $event->generationPayload();

            if ($remote !== null) {
                $this->applyToGeneration($stateMachine, $event, $remote);
            }

            $event->update(['processed_at' => now()]);
        });
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function applyToGeneration(GenerationStateMachine $stateMachine, WebhookEvent $event, array $remote): void
    {
        // Match on our own id too: the webhook can arrive before the POST response
        // that tells us Pixelforge's id.
        $localId = $remote['metadata']['local_id'] ?? null;

        $generation = Generation::query()
            ->where('pixelforge_id', $remote['id'])
            ->when(Str::isUuid($localId), fn ($query) => $query->orWhere('id', $localId))
            ->first();

        if ($generation === null) {
            Log::warning('Pixelforge event for an unknown generation.', [
                'event_id' => $event->event_id,
                'pixelforge_id' => $remote['id'],
            ]);

            return;
        }

        $stateMachine->apply($generation, $remote);
    }
}
