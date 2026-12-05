<?php

namespace Tests\Unit;

use App\Support\DeviceContext;
use App\Support\DeviceDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\TestCase as AppTestCase;

class DeviceDetectorTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string, 2: string}>
     */
    public static function userAgents(): array
    {
        return [
            'windows desktop' => [AppTestCase::DESKTOP_UA, DeviceContext::DESKTOP, DeviceContext::OS_WINDOWS],
            'mac desktop' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', DeviceContext::DESKTOP, DeviceContext::OS_MACOS],
            'linux desktop' => ['Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0', DeviceContext::DESKTOP, DeviceContext::OS_OTHER],
            'iphone' => [AppTestCase::IPHONE_UA, DeviceContext::MOBILE, DeviceContext::OS_IOS],
            'ipad' => [AppTestCase::IPAD_UA, DeviceContext::TABLET, DeviceContext::OS_IOS],
            'android phone' => [AppTestCase::ANDROID_PHONE_UA, DeviceContext::MOBILE, DeviceContext::OS_ANDROID],
            'empty' => ['', DeviceContext::DESKTOP, DeviceContext::OS_OTHER],
            'missing' => [null, DeviceContext::DESKTOP, DeviceContext::OS_OTHER],
        ];
    }

    #[DataProvider('userAgents')]
    public function test_classifies_user_agents(?string $ua, string $type, string $os): void
    {
        $device = (new DeviceDetector)->detect($ua);

        $this->assertSame($type, $device->type);
        $this->assertSame($os, $device->os);
    }
}
