<?php

namespace App\Services;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\CreditLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The single place where a generation's status and money change. Webhooks,
 * the submit job and the polling command all go through here.
 *
 * Every change runs in a transaction holding a lock on the generation row, and
 * a generation only moves to a higher-ranked status. Duplicated, late or
 * out-of-order updates are therefore no-ops, and succeeded/failed are final:
 * a generation is charged at most once.
 */
class GenerationStateMachine
{
    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly CreditLedger $ledger,
    ) {}

    /**
     * Apply what Pixelforge says about a generation (a webhook payload, a POST
     * response or a GET response: all carry the full generation object).
     *
     * @param  array<string, mixed>  $remote
     */
    public function apply(Generation $generation, array $remote): Generation
    {
        return DB::transaction(function () use ($generation, $remote): Generation {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            $this->rememberPixelforgeDetails($generation, $remote);

            $next = GenerationStatus::from($remote['status']);

            if ($next->rank() > $generation->status->rank()) {
                $this->moveTo($generation, $next, $remote);
            }

            $generation->save();

            return $generation;
        });
    }

    /**
     * We gave up submitting: nothing was created at Pixelforge as far as we know,
     * so nothing is charged and the hold goes back to the user.
     */
    public function markSubmitFailed(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message): Generation {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            // Pixelforge may have accepted it in the meantime (e.g. a webhook won the race).
            if ($generation->status !== GenerationStatus::PendingSubmit) {
                return $generation;
            }

            $generation->fill([
                'status' => GenerationStatus::SubmitFailed,
                'error_code' => $code,
                'error_message' => $message,
                'provider_cost_pico' => 0,
                'charged_pico' => 0,
                'completed_at' => now(),
            ])->save();

            $this->ledger->release($generation);

            return $generation;
        });
    }

    /**
     * Ids and rates are fixed at creation, so take them from whichever message
     * reaches us first: the webhook can beat the POST response.
     *
     * @param  array<string, mixed>  $remote
     */
    private function rememberPixelforgeDetails(Generation $generation, array $remote): void
    {
        $generation->pixelforge_id ??= $remote['id'];
        $generation->rates ??= $remote['rates'];
        $generation->submitted_at ??= $this->parseTime($remote['created_at'] ?? null);
        $generation->started_at ??= $this->parseTime($remote['started_at'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function moveTo(Generation $generation, GenerationStatus $next, array $remote): void
    {
        if ($generation->status === GenerationStatus::SubmitFailed) {
            // We had given up, but Pixelforge did accept it: its word wins.
            $generation->fill([
                'error_code' => null,
                'error_message' => null,
                'provider_cost_pico' => null,
                'charged_pico' => null,
                'completed_at' => null,
            ]);
        }

        $generation->status = $next;
        $generation->last_submit_error = null;

        match ($next) {
            GenerationStatus::Succeeded => $this->recordSuccess($generation, $remote),
            GenerationStatus::Failed => $this->recordFailure($generation, $remote),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function recordSuccess(Generation $generation, array $remote): void
    {
        /** @var array<string, string> $rates */
        $rates = $generation->rates;
        $providerCost = $this->calculator->providerCost($remote['usage'], $rates);

        $generation->fill([
            'usage' => $remote['usage'],
            'provider_cost_pico' => $providerCost,
            'charged_pico' => $this->calculator->charge($providerCost),
            'image_url' => $remote['image_url'],
            'image_url_expires_at' => $this->parseTime($remote['image_url_expires_at']),
            'completed_at' => $this->parseTime($remote['completed_at']),
        ]);

        $this->ledger->settle($generation);
    }

    /**
     * Failed generations are never billed.
     *
     * @param  array<string, mixed>  $remote
     */
    private function recordFailure(Generation $generation, array $remote): void
    {
        $generation->fill([
            'provider_cost_pico' => 0,
            'charged_pico' => 0,
            'error_code' => $remote['error']['code'] ?? 'generation_failed',
            'error_message' => $remote['error']['message'] ?? null,
            'completed_at' => $this->parseTime($remote['completed_at']),
        ]);

        $this->ledger->release($generation);
    }

    private function parseTime(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->utc();
    }
}
