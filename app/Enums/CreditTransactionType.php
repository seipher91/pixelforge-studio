<?php

namespace App\Enums;

/**
 * Every balance change is a ledger row; the balance is their sum.
 *
 * A generation's lifecycle in the ledger:
 *   hold    -max estimate  when it is submitted
 *   release +max estimate  when it ends, whatever the outcome
 *   settle  -actual charge only if it succeeded
 * so a succeeded generation nets to -charge and anything else nets to zero.
 */
enum CreditTransactionType: string
{
    case TopUp = 'topup';
    case Hold = 'hold';
    case Release = 'release';
    case Settle = 'settle';
}
