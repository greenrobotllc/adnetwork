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
        // false: paid ads only (the default on the mediation route unless the adserver sends true).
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
            // Adservers that predate the exchange do not send the flag: paid only for them, so an
            // exchange fill never cuts their waterfall short. A game asking directly has no waterfall.
            exchange: $request->has('exchange') ? $request->boolean('exchange') : ! $mediation,
        );
    }

    /** Maps the SDK platform onto the network's device targeting. */
    public function device(): DeviceContext
    {
        return match ($this->platform) {
            'ios' => DeviceContext::mobile(DeviceContext::OS_IOS),
            'ipados' => DeviceContext::tablet(DeviceContext::OS_IOS),
            'android' => DeviceContext::mobile(DeviceContext::OS_ANDROID),
            'macos', 'catalyst' => DeviceContext::desktop(DeviceContext::OS_MACOS),
            'windows' => DeviceContext::desktop(DeviceContext::OS_WINDOWS),
            default => DeviceContext::desktop(), // web, visionOS
        };
    }
}
