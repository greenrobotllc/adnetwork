<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\Widget;
use App\Services\ExchangeCredits;
use App\Support\PublicUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lets a connected adserver set up a publisher's apps and ad units
 * (PROTOCOL.md §9). New apps wait for admin approval like any other site.
 */
class PublisherAppsController extends Controller
{
    /** GET /api/v1/publisher/me */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'publisher' => ['name' => $user->name, 'email' => $user->email],
            'network' => ['name' => config('app.name'), 'url' => url('/')],
            'platforms' => Site::PLATFORMS,
            'exchange' => ['credit_micros' => (int) $user->exchange_credit_micros, 'modes' => array_keys(Site::EXCHANGE_MODES)],
        ]);
    }

    /** GET /api/v1/publisher/sites */
    public function index(Request $request): JsonResponse
    {
        $sites = Site::query()->where('user_id', $request->user()->id)->with('widgets')->orderBy('name')->get();

        return response()->json(['sites' => $sites->map(fn (Site $s) => $this->site($s))->values()]);
    }

    /** POST /api/v1/publisher/sites */
    public function storeSite(Request $request, ExchangeCredits $credits): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:191'],
            'url' => ['required', 'string', 'max:191', 'url:http,https'],
            'platform' => ['required', Rule::in(array_keys(Site::PLATFORMS))],
            'exchange_mode' => ['nullable', Rule::in(array_keys(Site::EXCHANGE_MODES))],
        ]);
        $site = new Site(array_filter($data, fn ($v) => $v !== null));
        $site->user_id = $request->user()->id;
        $site->approval_status = config('adnetwork.auto_approve_apps') ? Site::STATUS_APPROVED : Site::STATUS_PENDING;
        // One transaction: a failed starter grant must not leave an app behind for a retry to duplicate.
        DB::transaction(function () use ($site, $credits) {
            $site->save();
            if ($site->isApproved()) {
                $credits->grantStarter($site->user_id);
            }
        });

        return response()->json(['site' => $this->site($site->load('widgets'))], 201);
    }

    /** POST /api/v1/publisher/sites/{site}/units */
    public function storeUnit(Request $request, string $site): JsonResponse
    {
        $model = Site::query()->whereKey($site)->where('user_id', $request->user()->id)->first();
        if (! $model) {
            return response()->json(['error' => 'unknown_site'], 404);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:191'],
            'format' => ['required', 'in:banner,rewarded'],
            'reward_type' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_ -]+$/'],
            'reward_amount' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'rewards_per_device_per_day' => ['nullable', 'integer', 'min:1', 'max:500'],
            'callback_url' => ['nullable', 'url:https', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && $value !== '' && PublicUrl::check($value, (bool) config('adnetwork.reward_callbacks_allow_private')) === null) {
                    $fail('The callback must be an https URL on a public address.');
                }
            }],
        ]);

        $widget = new Widget(['name' => $data['name']]);
        if ($data['format'] === Widget::FORMAT_REWARDED) {
            $widget->format = Widget::FORMAT_REWARDED;
            $widget->fill([
                'reward_type' => $data['reward_type'] ?? 'coins',
                'reward_amount' => $data['reward_amount'] ?? 1,
                'rewards_per_device_per_day' => $data['rewards_per_device_per_day'] ?? 20,
                'callback_url' => $data['callback_url'] ?? null,
            ]);
        }
        $widget->user_id = $model->user_id;
        $widget->site_id = $model->id;
        $widget->status = 'approved';
        $widget->save();

        $unit = $this->unit($widget, $model);
        if ($widget->isRewarded()) {
            // Shown once, to the unit's owner: verifies callback signatures and receipts.
            $unit['callback_secret'] = $widget->secret;
        }

        return response()->json(['unit' => $unit], 201);
    }

    /** @return array<string, mixed> */
    private function site(Site $site): array
    {
        return [
            'id' => $site->id,
            'name' => $site->name,
            'url' => $site->url,
            'platform' => $site->platform,
            'approval_status' => $site->approval_status,
            'exchange_mode' => $site->exchange_mode,
            'units' => $site->widgets->map(fn (Widget $w) => $this->unit($w, $site))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function unit(Widget $w, Site $site): array
    {
        return array_filter([
            'key' => $w->isRewarded() ? $w->public_key : $w->id,
            'name' => $w->name,
            'format' => $w->format ?: Widget::FORMAT_BANNER,
            'site' => $site->name,
            'platform' => $site->platform,
            'approved' => $site->isApproved(),
            'reward_type' => $w->isRewarded() ? $w->reward_type : null,
            'reward_amount' => $w->isRewarded() ? $w->reward_amount : null,
        ], fn ($v) => $v !== null);
    }
}
