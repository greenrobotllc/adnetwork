<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Services\StripeGateway;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Starts an advertiser deposit through Stripe Checkout. The balance is NOT
 * credited here; StripeWebhookController credits it once Stripe confirms
 * payment.
 */
class DepositController extends Controller
{
    public function store(Request $request, StripeGateway $stripe): RedirectResponse
    {
        abort_unless(config('adnetwork.paid_ads'), 404);

        $min = config('adnetwork.deposit_min_cents') / 100;
        $max = config('adnetwork.deposit_max_cents') / 100;

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', "min:{$min}", "max:{$max}"],
        ]);

        $deposit = new Deposit([
            'amount_cents' => Money::toCents($data['amount']),
            'currency' => strtolower((string) config('adnetwork.currency', 'usd')),
        ]);
        $deposit->user_id = $request->user()->id;
        $deposit->status = Deposit::STATUS_PENDING;
        $deposit->save();

        try {
            $session = $stripe->createCheckoutSession(
                $deposit,
                $request->user(),
                route('account', ['deposited' => 'yes']),
                route('account', ['deposited' => 'cancelled']),
            );
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['amount' => 'Payments are temporarily unavailable. Please try again later.']);
        }

        $deposit->forceFill(['stripe_session_id' => $session['id']])->save();

        return redirect()->away($session['url'], 303);
    }
}
