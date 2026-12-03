<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RewardedImpression;
use App\Services\Rewarded\RewardedRequest;
use App\Services\Rewarded\RewardedServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Rewarded ads for game SDKs and adservers (PROTOCOL.md).
 */
class RewardedController extends Controller
{
    public function __construct(private readonly RewardedServer $server) {}

    /** GET /api/v1/rewarded/{unit}/ad: straight from a game SDK. */
    public function ad(Request $request, string $unit): JsonResponse|Response
    {
        $widget = $this->server->unit($unit);
        if ($widget === null) {
            return response()->json(['error' => 'unknown_unit'], 404);
        }

        return $this->answer($this->server->fill($widget, RewardedRequest::fromRequest($request, mediation: false)));
    }

    /** POST /api/v1/mediation/rewarded/{unit}/ad: an adserver with the publisher's API key. */
    public function mediationAd(Request $request, string $unit): JsonResponse|Response
    {
        $widget = $this->server->unit($unit);
        // Only the unit's own publisher may mediate it (and so speak for client IPs).
        if ($widget === null || $widget->site->user_id !== $request->user()->id) {
            return response()->json(['error' => 'unknown_unit'], 404);
        }

        return $this->answer($this->server->fill($widget, RewardedRequest::fromRequest($request, mediation: true)));
    }

    public function start(Request $request, string $token): Response|JsonResponse
    {
        $data = $request->validate(['device_id' => ['required', 'uuid']]);
        $imp = RewardedImpression::findByToken($token);
        if ($imp === null) {
            return response()->json(['error' => 'unknown_impression'], 404);
        }

        return $this->server->start($imp, $data['device_id'])
            ? response()->noContent()
            : response()->json(['error' => 'refused'], 409);
    }

    public function complete(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'],
            'watched_seconds' => ['nullable', 'numeric', 'min:0', 'max:3600'],
        ]);
        $imp = RewardedImpression::findByToken($token);
        if ($imp === null) {
            return response()->json(['rewarded' => false, 'reason' => 'unknown_impression'], 404);
        }

        $result = $this->server->complete($imp, $data['device_id']);

        return response()->json($result, $result['rewarded'] ? 200 : 409);
    }

    public function click(string $token): RedirectResponse|JsonResponse
    {
        $imp = RewardedImpression::findByToken($token);
        $url = $imp ? $this->server->click($imp) : null;

        return $url === null
            ? response()->json(['error' => 'unknown_impression'], 404)
            : redirect()->away($url);
    }

    /** @param array<string, mixed>|null $ad */
    private function answer(?array $ad): JsonResponse|Response
    {
        return $ad === null ? response()->noContent() : response()->json(['source' => 'server', 'ad' => $ad]);
    }
}
