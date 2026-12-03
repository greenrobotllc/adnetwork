<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\CreditAdjustment;
use App\Models\RewardedDailyReport;
use App\Services\ExchangeCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Request $request, ExchangeCredits $credits): View
    {
        $user = $request->user();
        $since = now()->subDays(29)->toDateString();

        return view('account.index', [
            'user' => $user,
            'exchange' => [
                'balance' => (int) $user->exchange_credit_micros,
                'earned' => (int) RewardedDailyReport::where('publisher_user_id', $user->id)->where('report_date', '>=', $since)->sum('credits_earned_micros'),
                'spent' => (int) RewardedDailyReport::where('advertiser_user_id', $user->id)->where('report_date', '>=', $since)->sum('credits_spent_micros'),
                'price' => $credits->pricePerViewMicros(),
                'earn' => $credits->earnedPerViewMicros(),
                'adjustments' => CreditAdjustment::where('user_id', $user->id)->latest('id')->limit(10)->get(),
            ],
            'newApiKey' => $request->session()->get('api_key'),
            'tokens' => ApiToken::query()->where('user_id', $request->user()->id)->whereNull('revoked_at')->latest()->get(),
            'apiUrl' => route('api.publisher_reports'),
            'today' => now()->toDateString(),
            'minDeposit' => config('adnetwork.deposit_min_cents') / 100,
            'maxDeposit' => config('adnetwork.deposit_max_cents') / 100,
        ]);
    }

    /**
     * Generate a new publisher API key. The plaintext is flashed once; only
     * its hash is stored, and any previous key stops working immediately.
     */
    /** Disconnects an app connected through the Connect flow. */
    public function revokeToken(Request $request, int $token): RedirectResponse
    {
        $model = ApiToken::query()->whereKey($token)->where('user_id', $request->user()->id)->firstOrFail();
        $model->revoke();

        return redirect()->route('account')->with('status', "Disconnected {$model->name}.");
    }

    public function rotateApiKey(Request $request): RedirectResponse
    {
        $plain = $request->user()->rotateApiKey();

        return redirect()->route('account')->with('api_key', $plain);
    }
}
