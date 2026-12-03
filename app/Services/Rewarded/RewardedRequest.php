<?php

namespace App\Services\Rewarded;

use App\Support\DeviceContext;
use Illuminate\Http\Request;

/**
 * A validated rewarded ad request: from a game SDK directly (viewer context
 * from the HTTP request) or from an adserver over the authenticated
 * mediation route (viewer context in the body).
 */
final readonly class RewardedRequest
{
    public const PLATFORMS = ['macos', 'ios', 'ipados', 'catalyst', 'visionos', 'android', 'windows', 'web'];

    public function __construct(
        public string $deviceId,
        public string $platform,
        public ?string $userId,
        public ?string $customData,
        public ?string $ip,
        public bool $viaMediation,
        // false: paid ads only, e.g. when an adserver has other paid sources further down its waterfall.
        public bool $exchange = true,
    ) {}

    public static function rules(bool $mediation): array
    {
        return [
            'device_id' => ['required', 'uuid'],
            'platform' => ['required', 'in:'.implode(',', self::PLATFORMS)],
            'os_version' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'sdk_version' => ['nullable', 'string', 'max:40'],
            'user_id' => ['nullable', 'string', 'max:128'],
            'custom_data' => ['nullable', 'string', 'max:1024'],
            'exchange' => ['nullable', 'boolean'],
        ] + ($mediation ? [
            'client_ip' => ['nullable', 'ip'],
            'user_agent' => ['nullable', 'string', 'max:512'],
        ] : []);
    }

    public static function fromRequest(Request $request, bool $mediation): self
    {
        $data = $request->validate(self::rules($mediation));

        return new self(
            deviceId: strtolower($data['device_id']),
            platform: $data['platform'],
            userId: $data['user_id'] ?? null,
            customData: $data['custom_data'] ?? null,
            // Only an authenticated adserver may speak for the viewer's IP.
            ip: $mediation ? ($data['client_ip'] ?? null) : $request->ip(),
            viaMediation: $mediation,
            exchange: $request->boolean('exchange', true),
        );
    }

    /** Maps the SDK platform onto the network's device targeting. */
    public function device(): DeviceContext
    {
        return match ($this->platform) {
            'ios' => DeviceContext::mobile(DeviceContext::OS_IOS),
            'ipados' => DeviceContext::tablet(DeviceContext::OS_IOS),
            'android' => DeviceContext::mobile(DeviceContext::OS_ANDROID),
            default => DeviceContext::desktop(), // macOS, Catalyst, Windows, web, visionOS
        };
    }
}
