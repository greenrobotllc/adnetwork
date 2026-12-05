<?php

namespace App\Support;

use Detection\Exception\MobileDetectException;
use Detection\MobileDetect;

/**
 * Classifies a User-Agent string into a DeviceContext.
 */
class DeviceDetector
{
    public function detect(?string $userAgent): DeviceContext
    {
        $userAgent = (string) $userAgent;

        $detect = new MobileDetect(null, ['autoInitOfHttpHeaders' => false]);
        $detect->setUserAgent($userAgent);

        try {
            $os = match (true) {
                $detect->is('iOS') => DeviceContext::OS_IOS,
                $detect->is('AndroidOS') => DeviceContext::OS_ANDROID,
                default => DeviceContext::OS_OTHER,
            };

            if ($detect->isTablet()) {
                return DeviceContext::tablet($os);
            }

            if ($detect->isMobile()) {
                return DeviceContext::mobile($os);
            }
        } catch (MobileDetectException) {
            // Fall through to desktop for empty / invalid user agents.
        }

        return DeviceContext::desktop(match (true) {
            str_contains($userAgent, 'Windows NT') => DeviceContext::OS_WINDOWS,
            str_contains($userAgent, 'Macintosh') => DeviceContext::OS_MACOS,
            default => DeviceContext::OS_OTHER,
        });
    }
}
