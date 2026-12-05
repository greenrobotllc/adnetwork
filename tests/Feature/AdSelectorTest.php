<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Block;
use App\Models\Campaign;
use App\Models\CampaignBlock;
use App\Models\Site;
use App\Models\TargetOnly;
use App\Models\Widget;
use App\Services\AdSelector;
use App\Support\DeviceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdSelectorTest extends TestCase
{
    use RefreshDatabase;

    private AdSelector $selector;

    private Widget $widget;

    protected function setUp(): void
    {
        parent::setUp();

        $this->selector = app(AdSelector::class);
        $this->widget = Widget::factory()->create();
    }

    public function test_selects_an_eligible_ad(): void
    {
        $ad = $this->makeAd();

        $this->assertTrue($this->select()?->is($ad));
    }

    public function test_returns_null_without_eligible_ads(): void
    {
        $this->assertNull($this->select());
    }

    public function test_excludes_unapproved_disabled_and_inactive(): void
    {
        $this->makeAd(adState: ['status' => Ad::STATUS_PENDING]);
        $this->makeAd(adState: ['enabled' => false]);
        $this->makeAd(['enabled' => false]);
        $this->makeAd(['status' => Campaign::STATUS_LOW_FUNDS]);
        $this->makeAd(['status' => Campaign::STATUS_REACHED_BUDGET]);
        $this->makeAd(['start_date' => now()->addDay()]);
        $this->makeAd(['end_date' => now()->subDay()]);

        $this->assertSame(0, $this->eligibleCount());
    }

    public function test_publisher_block_excludes_campaign(): void
    {
        $blocked = $this->makeAd();
        $allowed = $this->makeAd();
        Block::create(['site_id' => $this->widget->site_id, 'campaign_id' => $blocked->campaign_id]);

        $this->assertEligible([$allowed]);

        // A block on a different site has no effect here.
        $otherWidget = Widget::factory()->create();
        $this->assertSame(2, $this->selector->eligible($otherWidget, DeviceContext::desktop(), null)->count());
    }

    public function test_advertiser_blacklist_excludes_site(): void
    {
        $blacklisted = $this->makeAd();
        $allowed = $this->makeAd();
        CampaignBlock::create(['site_id' => $this->widget->site_id, 'campaign_id' => $blacklisted->campaign_id]);

        $this->assertEligible([$allowed]);
    }

    public function test_whitelist_only_campaign_runs_only_on_targeted_sites(): void
    {
        $whitelisted = $this->makeAd(['whitelist_only' => true]);

        $this->assertEligible([]);

        TargetOnly::create(['site_id' => $this->widget->site_id, 'campaign_id' => $whitelisted->campaign_id]);
        $this->assertEligible([$whitelisted]);

        $elsewhere = Widget::factory()->for(Site::factory())->create();
        $this->assertSame(0, $this->selector->eligible($elsewhere, DeviceContext::desktop(), null)->count());
    }

    public function test_country_targeting(): void
    {
        $everywhere = $this->makeAd();
        $usCa = $this->makeAd(['all_countries' => false, 'countries' => 'us,ca']);
        $gbOnly = $this->makeAd(['all_countries' => false, 'countries' => 'gb']);
        // "aus" style substring must not match "us".
        $auSe = $this->makeAd(['all_countries' => false, 'countries' => 'au,se']);

        $this->assertEligible([$everywhere, $usCa], country: 'us');
        $this->assertEligible([$everywhere, $usCa], country: 'ca');
        $this->assertEligible([$everywhere, $gbOnly], country: 'gb');
        $this->assertEligible([$everywhere, $auSe], country: 'se');
        // Unknown country: only "all countries" campaigns.
        $this->assertEligible([$everywhere], country: null);
    }

    public function test_device_and_os_targeting(): void
    {
        $all = $this->makeAd();
        $desktopOnly = $this->makeAd(['all_devices' => false, 'desktop_enabled' => true, 'mobile_enabled' => false, 'tablet_enabled' => false]);
        $mobileIos = $this->makeAd(['all_devices' => false, 'desktop_enabled' => false, 'mobile_enabled' => true, 'tablet_enabled' => false,
            'all_operating_systems' => false, 'ios_enabled' => true, 'android_enabled' => false]);
        $mobileAndroid = $this->makeAd(['all_devices' => false, 'desktop_enabled' => false, 'mobile_enabled' => true, 'tablet_enabled' => false,
            'all_operating_systems' => false, 'ios_enabled' => false, 'android_enabled' => true]);
        $tabletAnyOs = $this->makeAd(['all_devices' => false, 'desktop_enabled' => false, 'mobile_enabled' => false, 'tablet_enabled' => true,
            'all_operating_systems' => true]);

        $this->assertEligible([$all, $desktopOnly], DeviceContext::desktop());
        $this->assertEligible([$all, $mobileIos], DeviceContext::mobile(DeviceContext::OS_IOS));
        $this->assertEligible([$all, $mobileAndroid], DeviceContext::mobile(DeviceContext::OS_ANDROID));
        $this->assertEligible([$all], DeviceContext::mobile(DeviceContext::OS_OTHER));
        $this->assertEligible([$all, $tabletAnyOs], DeviceContext::tablet(DeviceContext::OS_ANDROID));
    }

    public function test_mac_and_windows_targeting(): void
    {
        $all = $this->makeAd();
        $windowsOnly = $this->makeAd(['all_devices' => false, 'desktop_enabled' => true, 'mobile_enabled' => false, 'tablet_enabled' => false,
            'all_operating_systems' => false, 'ios_enabled' => false, 'android_enabled' => false, 'macos_enabled' => false, 'windows_enabled' => true]);
        $macOnly = $this->makeAd(['all_devices' => false, 'desktop_enabled' => true, 'mobile_enabled' => false, 'tablet_enabled' => false,
            'all_operating_systems' => false, 'ios_enabled' => false, 'android_enabled' => false, 'macos_enabled' => true, 'windows_enabled' => false]);

        $this->assertEligible([$all, $windowsOnly], DeviceContext::desktop(DeviceContext::OS_WINDOWS));
        $this->assertEligible([$all, $macOnly], DeviceContext::desktop(DeviceContext::OS_MACOS));
        // Unknown desktops (Linux, no user agent) are not OS-filtered.
        $this->assertEligible([$all, $windowsOnly, $macOnly], DeviceContext::desktop());
        $this->assertEligible([$all], DeviceContext::mobile(DeviceContext::OS_IOS));
    }

    public function test_weighted_pick_prefers_higher_weight(): void
    {
        $light = $this->makeAd(adState: ['weight' => 0.1]);
        $heavy = $this->makeAd(adState: ['weight' => 10]);

        // With the same random draw for every candidate, the heavier ad wins.
        $picked = $this->selector->select($this->widget, DeviceContext::desktop(), null, fn () => 0.5);
        $this->assertTrue($picked->is($heavy));
        $this->assertFalse($picked->is($light));
    }

    /**
     * @param  array<string, mixed>  $campaignState
     * @param  array<string, mixed>  $adState
     */
    private function makeAd(array $campaignState = [], array $adState = []): Ad
    {
        $campaign = Campaign::factory()->create($campaignState);

        return Ad::factory()->for($campaign)->create($adState);
    }

    private function select(?DeviceContext $device = null, ?string $country = null): ?Ad
    {
        return $this->selector->select($this->widget, $device ?? DeviceContext::desktop(), $country);
    }

    private function eligibleCount(): int
    {
        return $this->selector->eligible($this->widget, DeviceContext::desktop(), null)->count();
    }

    /**
     * @param  list<Ad>  $expected
     */
    private function assertEligible(array $expected, ?DeviceContext $device = null, ?string $country = null): void
    {
        $ids = $this->selector->eligible($this->widget, $device ?? DeviceContext::desktop(), $country)
            ->pluck('ads.id')->sort()->values()->all();

        $this->assertSame(collect($expected)->pluck('id')->sort()->values()->all(), $ids);
    }
}
