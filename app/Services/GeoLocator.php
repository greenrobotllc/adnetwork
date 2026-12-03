<?php

namespace App\Services;

use Illuminate\Http\Request;
use Throwable;

/**
 * Resolves the visitor's country (lower-case ISO alpha-2) for targeting.
 */
class GeoLocator
{
    public function countryCode(Request $request): ?string
    {
        $header = config('adnetwork.country_header');
        if ($header && ($fromHeader = $this->normalize($request->header($header)))) {
            return $fromHeader;
        }

        return $this->countryForIp($request->ip());
    }

    /**
     * Country for an explicit IP (rewarded mediation passes the player's IP).
     */
    public function countryForIp(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        try {
            $location = geoip()->getLocation($ip);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if ($location->default ?? false) {
            return null;
        }

        return $this->normalize($location->iso_code ?? null);
    }

    private function normalize(mixed $code): ?string
    {
        if (! is_string($code) || ! preg_match('/^[A-Za-z]{2}$/', $code)) {
            return null;
        }

        return strtolower($code);
    }
}
