<?php

namespace App\Services\Billing;

/**
 * What a generation can cost before it runs. Text and reasoning token counts are
 * only known afterwards, so the honest answer is a range.
 */
final readonly class CostEstimate
{
    public function __construct(
        public int $minProviderCostPico,
        public int $maxProviderCostPico,
        public int $minChargePico,
        public int $maxChargePico,
    ) {}
}
