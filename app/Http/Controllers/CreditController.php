<?php

namespace App\Http\Controllers;

use App\Services\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CreditController extends Controller
{
    /**
     * A fake purchase: no payment provider, the credits are simply added.
     */
    public function store(Request $request, CreditLedger $ledger): RedirectResponse
    {
        $amount = config()->string('pixelforge.top_up_usd');

        $ledger->topUp($request->user(), Money::usdToPico($amount));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added $:amount in credits.', ['amount' => $amount])]);

        return back();
    }
}
