<?php

namespace Tests;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use App\Services\GeoLocator;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    /** Country returned by the fake GeoLocator (lower-case ISO or null). */
    protected ?string $fakeCountry = null;

    public const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    public const IPHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    public const IPAD_UA = 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    public const ANDROID_PHONE_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        // Never hit a real GeoIP service from tests.
        $test = $this;
        $this->app->instance(GeoLocator::class, new class($test) extends GeoLocator
        {
            public function __construct(private readonly TestCase $test) {}

            public function countryCode(Request $request): ?string
            {
                return $this->test->fakeCountry();
            }

            public function countryForIp(?string $ip): ?string
            {
                return $this->test->fakeCountry();
            }
        });

        // No real DNS from tests: hosts containing "internal" resolve to a private
        // address, everything else to a public documentation-free address.
        PublicUrl::$resolver = fn (string $host) => str_contains($host, 'internal') ? ['10.0.0.5'] : ['93.184.215.14'];

    }

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }

    public function fakeCountry(): ?string
    {
        return $this->fakeCountry;
    }

    /**
     * An approved publisher site + widget and an active advertiser campaign
     * with one approved ad.
     *
     * @param  array<string, mixed>  $campaignState
     * @return array{advertiser: User, publisher: User, site: Site, widget: Widget, campaign: Campaign, ad: Ad}
     */
    protected function adNetwork(array $campaignState = [], int $advertiserBalance = 10_000): array
    {
        $advertiser = User::factory()->withBalance($advertiserBalance)->create();
        $publisher = User::factory()->create();

        $site = Site::factory()->for($publisher)->create();
        $widget = Widget::factory()->for($site)->create(['user_id' => $publisher->id]);

        $campaign = Campaign::factory()->for($advertiser)->create($campaignState);
        $ad = Ad::factory()->for($campaign)->create(['user_id' => $advertiser->id]);

        return compact('advertiser', 'publisher', 'site', 'widget', 'campaign', 'ad');
    }
}
