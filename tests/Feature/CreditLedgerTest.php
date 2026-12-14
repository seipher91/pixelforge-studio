<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Services\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

class CreditLedgerTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_hold_settle_and_release_net_to_exactly_the_charge(): void
    {
        $user = $this->userWithBalance('1.00');
        $generation = $this->heldGeneration($user, attributes: ['estimate_max_charge_pico' => Money::usdToPico('0.4')]);
        $this->assertSame(Money::usdToPico('0.6'), $user->balancePico());

        $generation->update(['charged_pico' => Money::usdToPico('0.25')]);
        $ledger = app(CreditLedger::class);
        $ledger->settle($generation);
        $ledger->settle($generation);
        $ledger->release($generation);

        $this->assertSame(Money::usdToPico('0.75'), $user->balancePico());
        $this->assertSame(3, $generation->creditTransactions()->count());
    }

    public function test_the_database_refuses_a_second_charge_for_the_same_generation(): void
    {
        $generation = $this->heldGeneration($this->userWithBalance());

        $this->expectException(UniqueConstraintViolationException::class);

        CreditTransaction::create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransactionType::Hold,
            'amount_pico' => -1,
        ]);
    }
}
