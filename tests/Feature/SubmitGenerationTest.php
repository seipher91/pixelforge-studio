<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\GenerationStateMachine;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    private const string GENERATIONS_URL = 'pixelforge.test/v1/generations';

    /**
     * Runs the job the way a worker would after a release: freshly loaded from the database.
     */
    private function runJob(Generation $generation): SubmitGeneration
    {
        $job = (new SubmitGeneration($generation->fresh()))->withFakeQueueInteractions();
        $job->handle(app(PixelforgeClient::class), app(GenerationStateMachine::class));

        return $job;
    }

    public function test_an_accepted_generation_stores_the_pixelforge_id_and_rates(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false, attributes: [
            'reference_images' => ['https://example.com/style.png'],
        ]);
        Http::fake([self::GENERATIONS_URL => Http::response(PixelforgeFixtures::generation('gen_NEW', $generation->id), 202)]);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_NEW', $generation->pixelforge_id);
        $this->assertSame(PixelforgeFixtures::rates(), $generation->rates);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $generation->id)
            && $request->hasHeader('Authorization', 'Bearer pf_test_dummy')
            && $request['metadata'] === ['local_id' => $generation->id]
            && $request['reference_images'] === ['https://example.com/style.png']
            && $request['quality'] === 'medium');
    }

    public function test_overloaded_is_retried_with_the_same_key_honouring_retry_after_then_given_up(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user, queued: false);
        Http::fake([self::GENERATIONS_URL => Http::response($this->pixelforgeError('overloaded'), 503, ['Retry-After' => '2'])]);

        // Retry-After is a floor; the delay grows each time: max(2, 2^attempt).
        $this->runJob($generation)->assertReleased(delay: 2);
        $this->runJob($generation)->assertReleased(delay: 4);
        $this->runJob($generation)->assertReleased(delay: 8);
        $this->runJob($generation)->assertReleased(delay: 16);
        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::SubmitFailed, $generation->status);
        $this->assertSame(5, $generation->submit_attempts);
        $this->assertSame(0, $generation->charged_pico);
        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());

        $keys = collect(Http::recorded())->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0])->unique();
        $this->assertCount(5, Http::recorded());
        $this->assertSame([$generation->id], $keys->values()->all());
    }

    public function test_a_retry_that_succeeds_uses_the_same_key(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        Http::fake([self::GENERATIONS_URL => Http::sequence()
            ->push($this->pixelforgeError('rate_limit_exceeded'), 429, ['Retry-After' => '7'])
            ->push(PixelforgeFixtures::generation('gen_OK', $generation->id), 202),
        ]);

        $this->runJob($generation)->assertReleased(delay: 7);
        $this->runJob($generation)->assertNotReleased();

        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
        $this->assertSame(2, $generation->submit_attempts);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $generation->id));
    }

    public function test_a_full_concurrency_slot_waits_without_using_up_attempts(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        Http::fake([self::GENERATIONS_URL => Http::response($this->pixelforgeError('concurrency_limit_exceeded'), 429, ['Retry-After' => '5'])]);

        foreach (range(1, 8) as $ignored) {
            $this->runJob($generation)->assertReleased(delay: 5);
        }

        $generation->refresh();
        $this->assertSame(GenerationStatus::PendingSubmit, $generation->status);
        $this->assertSame(0, $generation->submit_attempts);
        $this->assertSame('concurrency_limit_exceeded', $generation->last_submit_error);
    }

    public function test_the_job_gives_up_when_it_runs_out_of_time(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user, queued: false);

        (new SubmitGeneration($generation))->failed(null);

        $generation->refresh();
        $this->assertSame(GenerationStatus::SubmitFailed, $generation->status);
        $this->assertSame('submit_timeout', $generation->error_code);
        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());
    }

    public function test_a_blocked_prompt_fails_immediately_and_costs_nothing(): void
    {
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user, queued: false);
        Http::fake([self::GENERATIONS_URL => Http::response(
            $this->pixelforgeError('content_policy_violation', 'The prompt was rejected by the content policy.'), 400,
        )]);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::SubmitFailed, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertSame('The prompt was rejected by the content policy.', $generation->error_message);
        $this->assertSame(0, $generation->charged_pico);
        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());
    }

    public function test_the_daily_quota_is_not_retried(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        Http::fake([self::GENERATIONS_URL => Http::response($this->pixelforgeError('daily_limit_exceeded'), 429)]);

        $this->runJob($generation)->assertNotReleased();

        $this->assertSame(GenerationStatus::SubmitFailed, $generation->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_a_network_error_is_retried(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance(), queued: false);
        Http::fake([self::GENERATIONS_URL => fn () => throw new ConnectionException('Connection timed out')]);

        $this->runJob($generation)->assertReleased(delay: 2);

        $this->assertSame('connection_error', $generation->refresh()->last_submit_error);
    }

    public function test_pixelforge_wins_over_a_local_give_up(): void
    {
        // Every POST timed out, so we gave up, but one of them did reach Pixelforge.
        $user = $this->userWithBalance('5.00');
        $generation = $this->heldGeneration($user, queued: false);
        app(GenerationStateMachine::class)->markSubmitFailed($generation, 'connection_error', 'Gave up.');

        $this->postWebhook(PixelforgeFixtures::event('evt_late', 'generation.succeeded', $this->remoteFor($generation, 'succeeded')))
            ->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertNull($generation->error_code);
        $this->assertSame(Money::usdToPico('0.3818875'), $generation->charged_pico);
        // Pixelforge billed it, so the user pays for it exactly once.
        $this->assertSame(Money::usdToPico('5.00') - Money::usdToPico('0.3818875'), $user->balancePico());
    }
}
