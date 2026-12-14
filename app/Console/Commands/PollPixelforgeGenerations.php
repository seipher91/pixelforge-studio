<?php

namespace App\Console\Commands;

use App\Models\Generation;
use App\Services\GenerationStateMachine;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Safety net for lost webhooks: re-read generations that Pixelforge is still
 * working on and that we haven't heard about for a while. Uses the same state
 * machine as the webhooks, so it can't double-charge or move a status back.
 */
#[Signature('pixelforge:poll')]
#[Description('Refresh in-flight generations from the Pixelforge API')]
class PollPixelforgeGenerations extends Command
{
    public function handle(PixelforgeClient $pixelforge, GenerationStateMachine $stateMachine): int
    {
        $generations = Generation::query()
            ->staleInFlight(config()->integer('pixelforge.poll_after_seconds'))
            ->oldest()
            ->get();

        foreach ($generations as $generation) {
            try {
                $updated = $stateMachine->apply($generation, $pixelforge->retrieveGeneration((string) $generation->pixelforge_id));
                $this->line("{$generation->pixelforge_id}: {$updated->status->value}");
            } catch (ConnectionException|RequestException $exception) {
                // One bad response shouldn't stop the others; the next run tries again.
                report($exception);
                $this->warn("{$generation->pixelforge_id}: {$exception->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
