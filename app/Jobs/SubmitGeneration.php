<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\GenerationStateMachine;
use App\Services\Pixelforge\PixelforgeClient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * POSTs a generation to Pixelforge. Every attempt sends the same Idempotency-Key
 * (our generation id), so a retry after a timeout can never create a second one.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    // Unexpected exceptions (not 429/503/timeouts, which release() handles) back off and
    // give up after a few tries instead of re-POSTing in a tight loop until retryUntil().
    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public Generation $generation) {}

    /**
     * Waiting for a free concurrency slot can take a while, so the job is bounded
     * by time; retryable errors are bounded separately by submit.max_attempts.
     */
    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->addMinutes(config()->integer('pixelforge.submit.give_up_after_minutes'));
    }

    public function handle(PixelforgeClient $pixelforge, GenerationStateMachine $stateMachine): void
    {
        // Already accepted (a webhook can beat our POST response) or already given up.
        if ($this->generation->status !== GenerationStatus::PendingSubmit) {
            return;
        }

        try {
            $response = $pixelforge->createGeneration($this->generation);
        } catch (ConnectionException) {
            // The request may or may not have reached Pixelforge: retrying with the same key is safe.
            $this->retryLater($stateMachine, 'connection_error', retryAfter: 0);

            return;
        }

        $code = $response->json('error.code');

        match (true) {
            $response->status() === 202 => $this->accepted($stateMachine, $response),
            $code === 'concurrency_limit_exceeded' => $this->waitForFreeSlot($response),
            $code === 'daily_limit_exceeded' => $stateMachine->markSubmitFailed(
                $this->generation, $code, __('The daily Pixelforge quota is used up. Try again after midnight UTC. You were not charged.'),
            ),
            $response->status() === 429, $response->serverError() => $this->retryLater(
                $stateMachine, $code ?? "http_{$response->status()}", (int) $response->header('Retry-After'),
            ),
            default => $stateMachine->markSubmitFailed(
                $this->generation,
                $code ?? "http_{$response->status()}",
                $response->json('error.message') ?? __('Pixelforge rejected the request. You were not charged.'),
            ),
        };
    }

    /**
     * Called by the queue when the job runs out of time (retryUntil) or crashes.
     */
    public function failed(?Throwable $exception): void
    {
        app(GenerationStateMachine::class)->markSubmitFailed(
            $this->generation,
            'submit_timeout',
            __('Pixelforge stayed busy for too long, so we stopped trying. You were not charged.'),
        );
    }

    private function accepted(GenerationStateMachine $stateMachine, Response $response): void
    {
        $this->generation->increment('submit_attempts');

        $stateMachine->apply($this->generation, $response->json());
    }

    /**
     * 429 concurrency_limit_exceeded: the account already has 3 generations running.
     * That's normal back-pressure, not a failure, so it doesn't use up an attempt.
     */
    private function waitForFreeSlot(Response $response): void
    {
        $this->generation->update(['last_submit_error' => 'concurrency_limit_exceeded']);

        $this->release(max(1, (int) $response->header('Retry-After')));
    }

    /**
     * Overloaded, rate limited or a network error: wait at least Retry-After and
     * back off further each time, until we run out of attempts.
     */
    private function retryLater(GenerationStateMachine $stateMachine, string $code, int $retryAfter): void
    {
        $attempts = $this->generation->submit_attempts + 1;
        $this->generation->update(['submit_attempts' => $attempts, 'last_submit_error' => $code]);

        if ($attempts >= config()->integer('pixelforge.submit.max_attempts')) {
            $stateMachine->markSubmitFailed(
                $this->generation,
                $code,
                __('Pixelforge is overloaded right now. We tried :attempts times; you were not charged.', ['attempts' => $attempts]),
            );

            return;
        }

        $this->release(max($retryAfter, 2 ** $attempts));
    }
}
