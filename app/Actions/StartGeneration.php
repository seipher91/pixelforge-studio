<?php

namespace App\Actions;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\CreditLedger;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartGeneration
{
    public function __construct(
        private readonly PixelforgeClient $pixelforge,
        private readonly CostCalculator $calculator,
        private readonly CreditLedger $ledger,
    ) {}

    /**
     * Price the request, reserve the most it can cost from the user's balance,
     * store it and queue the submission. Pixelforge is called from the job, so
     * the user gets an answer immediately.
     *
     * @param  list<string>  $referenceImages
     */
    public function handle(User $user, string $prompt, ImageSize $size, ImageQuality $quality, array $referenceImages): Generation
    {
        $estimate = $this->calculator->estimate(
            $this->pixelforge->pricing(),
            $prompt,
            $size->value,
            $quality->value,
            count($referenceImages),
        );

        $generation = DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $estimate): Generation {
            // Serialises submissions per user, so two at once can't both spend the same balance.
            User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->balancePico() < $estimate->maxChargePico) {
                throw ValidationException::withMessages([
                    'balance' => __('This image can cost up to $:amount and your balance does not cover it. Buy credits to continue.', [
                        'amount' => Money::picoToUsd($estimate->maxChargePico, 6),
                    ]),
                ]);
            }

            $generation = $user->generations()->create([
                'status' => GenerationStatus::PendingSubmit,
                'prompt' => $prompt,
                'size' => $size->value,
                'quality' => $quality->value,
                'reference_images' => $referenceImages,
                'estimate_min_charge_pico' => $estimate->minChargePico,
                'estimate_max_charge_pico' => $estimate->maxChargePico,
            ]);

            $this->ledger->hold($generation);

            return $generation;
        });

        SubmitGeneration::dispatch($generation);

        return $generation;
    }
}
