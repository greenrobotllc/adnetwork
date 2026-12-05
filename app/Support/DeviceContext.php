<?php

namespace App\Support;

/**
 * What kind of device an ad request came from.
 */
final readonly class DeviceContext
{
    public const DESKTOP = 'desktop';

    public const TABLET = 'tablet';

    public const MOBILE = 'mobile';

    public const OS_IOS = 'ios';

    public const OS_ANDROID = 'android';

    public const OS_MACOS = 'macos';

    public const OS_WINDOWS = 'windows';

    public const OS_OTHER = 'other';

    public function __construct(
        public string $type,
        public string $os = self::OS_OTHER,
    ) {}

    public static function desktop(string $os = self::OS_OTHER): self
    {
        return new self(self::DESKTOP, $os);
    }

    public static function tablet(string $os): self
    {
        return new self(self::TABLET, $os);
    }

    public static function mobile(string $os): self
    {
        return new self(self::MOBILE, $os);
    }
}
