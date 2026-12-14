<?php

namespace App\Services\Billing;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;

/**
 * The only place balances change. Generation entries are written with
 * createOrFirst on the unique (generation_id, type) pair, so calling any of
 * these twice for the same generation is harmless: nothing is booked twice.
 */
class CreditLedger
{
    public function topUp(User $user, int $amountPico): CreditTransaction
    {
        return $user->creditTransactions()->create([
            'type' => CreditTransactionType::TopUp,
            'amount_pico' => $amountPico,
        ]);
    }

    /**
     * Reserve the most the generation can cost. Call inside a transaction that
     * holds a lock on the user row, after checking the balance covers it.
     */
    public function hold(Generation $generation): void
    {
        $this->book($generation, CreditTransactionType::Hold, -$generation->estimate_max_charge_pico);
    }

    /**
     * The generation is over: give back whatever was held.
     */
    public function release(Generation $generation): void
    {
        $hold = $generation->creditTransactions()
            ->where('type', CreditTransactionType::Hold)
            ->first();

        if ($hold !== null) {
            $this->book($generation, CreditTransactionType::Release, -$hold->amount_pico);
        }
    }

    /**
     * The generation succeeded: release the hold and take the actual charge.
     * The charge is never capped at the hold; the user pays what it cost.
     */
    public function settle(Generation $generation): void
    {
        $this->release($generation);
        $this->book($generation, CreditTransactionType::Settle, -(int) $generation->charged_pico);
    }

    private function book(Generation $generation, CreditTransactionType $type, int $amountPico): void
    {
        if ($generation->user_id === null) {
            return;
        }

        CreditTransaction::createOrFirst(
            ['generation_id' => $generation->id, 'type' => $type],
            ['user_id' => $generation->user_id, 'amount_pico' => $amountPico],
        );
    }
}
