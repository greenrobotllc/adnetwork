<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.index', [
            'user' => $request->user(),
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
