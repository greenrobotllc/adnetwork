<?php

namespace Tests\Feature;

use App\Jobs\SendRewardCallback;
use App\Models\Ad;
use App\Models\Campaign;
use App\Models\RewardedImpression;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use App\Services\Rewarded\RewardSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RewardedAdsTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = '4b4f6e0c-8c55-4a3c-9a43-6a1b2c3d4e5f';

    private User $publisher;

    private User $advertiser;

    private Widget $unit;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));

        $this->publisher = User::factory()->create();
        $site = Site::factory()->for($this->publisher)->create(['platform' => 'macos']);
        $this->unit = Widget::factory()->rewarded(50, 'gold')->create(['site_id' => $site->id]);

        $this->advertiser = User::factory()->withBalance(10_000)->create(); // $100
        // $15 CPM: 15,000 micros (1.5 cents) per completed view.
        $this->campaign = Campaign::factory()->rewarded(15.0)->for($this->advertiser)->create();
        Ad::factory()->rewarded()->create(['campaign_id' => $this->campaign->id, 'user_id' => $this->advertiser->id]);
    }

    private function adUrl(array $query = []): string
    {
        return "/api/v1/rewarded/{$this->unit->public_key}/ad?".http_build_query($query + ['device_id' => self::DEVICE, 'platform' => 'macos']);
    }

    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH);
    }

    /** Fetch, start, wait, complete. */
    private function watch(array $query = []): array
    {
        $ad = $this->getJson($this->adUrl($query))->assertOk()->json('ad');
        $this->postJson($this->path($ad['start_url']), ['device_id' => self::DEVICE])->assertNoContent();
        $this->travel(16)->seconds();

        return $this->postJson($this->path($ad['complete_url']), ['device_id' => self::DEVICE])->json() + ['ad' => $ad];
    }

    public function test_rewarded_units_get_keys_and_encrypted_secrets(): void
    {
        $this->assertMatchesRegularExpression('/^ru_[a-z0-9]{20}$/', $this->unit->public_key);
        $this->assertNotSame($this->unit->secret, $this->unit->getRawOriginal('secret'));
        $this->assertNull(Widget::factory()->create()->public_key, 'banner widgets have no rewarded key');
    }

    public function test_full_flow_bills_advertiser_and_credits_publisher_in_micros(): void
    {
        Queue::fake();
        $this->unit->update(['callback_url' => 'https://game.example.com/cb']);

        $res = $this->getJson($this->adUrl(['user_id' => 'p7']))->assertOk();
        $this->assertEmpty($res->headers->getCookies());
        $ad = $res->json('ad');
        $this->assertSame('server', $res->json('source'));
        $this->assertSame(['type' => 'gold', 'amount' => 50], $ad['reward']);
        $this->assertSame('video', $ad['format']);
        $this->assertStringContainsString('creatives/sample.mp4', $ad['media_url']);

        $complete = $this->path($ad['complete_url']);
        $this->postJson($complete, ['device_id' => self::DEVICE])->assertStatus(409)->assertJson(['reason' => 'not_started']);
        $this->postJson($this->path($ad['start_url']), ['device_id' => self::DEVICE])->assertNoContent();
        $this->postJson($complete, ['device_id' => self::DEVICE])->assertStatus(409)->assertJson(['reason' => 'too_soon']);

        $this->travel(15)->seconds();
        $ok = $this->postJson($complete, ['device_id' => self::DEVICE])->assertOk()->assertJson(['rewarded' => true]);
        $this->postJson($complete, ['device_id' => self::DEVICE])->assertStatus(409)->assertJson(['reason' => 'already_completed']);

        $payload = RewardSigner::verifyReceipt($ok->json('receipt'), $this->unit->fresh()->secret);
        $this->assertSame(['p7', 'gold', 50], [$payload['user_id'], $payload['reward_type'], $payload['reward_amount']]);

        // 15,000 micros: 1 cent debited, 5,000 micros carried. Publisher 70% = 10,500 micros: 1 cent + 500 carried.
        $adv = $this->advertiser->fresh();
        $pub = $this->publisher->fresh();
        $this->assertSame([9_999, 5_000], [$adv->advertiser_balance, $adv->advertiser_micros_pending]);
        $this->assertSame([1, 500], [$pub->publisher_balance, $pub->publisher_micros_pending]);

        $imp = RewardedImpression::query()->sole();
        $this->assertSame([15_000, 10_500], [$imp->cost_micros, $imp->publisher_micros]);

        Queue::assertPushed(SendRewardCallback::class, fn (SendRewardCallback $job) => str_starts_with($job->url, 'https://game.example.com/cb?ad_network=liberty&')
            && RewardSigner::verifyCallbackQuery(parse_url($job->url, PHP_URL_QUERY), $this->unit->fresh()->secret));

        // Click: stored landing page only, never a URL from the request.
        $this->get($this->path($ad['click_url']).'?url=https://evil.example')->assertRedirect('https://example.com/landing');
    }

    public function test_click_goes_to_the_players_platform_store_link(): void
    {
        Ad::query()->update([
            'url_windows' => 'https://apps.microsoft.com/detail/9N9DTX5N3690',
            'url_ios' => 'https://apps.apple.com/app/id6838172356',
            'url_android' => 'javascript:alert(1)', // a bad stored link falls back to the main url
            'url_macos' => 'store.example/game', // so does one without a scheme
        ]);
        $expected = [
            'windows' => 'https://apps.microsoft.com/detail/9N9DTX5N3690',
            'ios' => 'https://apps.apple.com/app/id6838172356',
            'android' => 'https://example.com/landing',
            'macos' => 'https://example.com/landing',
            'web' => 'https://example.com/landing',
        ];
        $this->campaign->update(['all_devices' => true, 'all_operating_systems' => true]);
        Ad::query()->update(['all_devices' => true, 'all_operating_systems' => true]);

        foreach ($expected as $platform => $destination) {
            $device = '4b4f6e0c-8c55-4a3c-9a43-'.str_pad((string) crc32($platform), 12, '0', STR_PAD_LEFT);
            $ad = $this->getJson($this->adUrl(['platform' => $platform, 'device_id' => substr($device, 0, 36)]))->assertOk()->json('ad');
            $this->get($this->path($ad['click_url']))->assertRedirect($destination);
        }
    }

    public function test_windows_only_campaign_fills_windows_but_not_mac(): void
    {
        $this->campaign->update(['all_devices' => false, 'desktop_enabled' => true, 'mobile_enabled' => false, 'tablet_enabled' => false,
            'all_operating_systems' => false, 'android_enabled' => false, 'ios_enabled' => false, 'macos_enabled' => false, 'windows_enabled' => true]);
        $this->campaign->ads()->each(fn (Ad $ad) => $ad->fillFromCampaign($this->campaign)->save());

        $this->getJson($this->adUrl(['platform' => 'windows']))->assertOk()->assertJsonPath('ad.format', 'video');
        $this->getJson($this->adUrl(['platform' => 'macos']))->assertNoContent();
        $this->getJson($this->adUrl(['platform' => 'catalyst']))->assertNoContent();
        $this->getJson($this->adUrl(['platform' => 'android']))->assertNoContent();
    }

    public function test_remainders_carry_so_no_money_is_lost_to_rounding(): void
    {
        foreach (range(1, 4) as $i) {
            $this->assertTrue($this->watch()['rewarded']);
        }
        // 4 × 15,000 = 60,000 micros = 6 cents exactly; publisher 4 × 10,500 = 42,000 = 4 cents + 2,000.
        $adv = $this->advertiser->fresh();
        $pub = $this->publisher->fresh();
        $this->assertSame([9_994, 0], [$adv->advertiser_balance, $adv->advertiser_micros_pending]);
        $this->assertSame([4, 2_000], [$pub->publisher_balance, $pub->publisher_micros_pending]);
    }

    public function test_daily_cap_device_binding_and_forged_tokens(): void
    {
        $this->unit->update(['rewards_per_device_per_day' => 1]);
        $this->assertTrue($this->watch()['rewarded']);
        $second = $this->watch();
        $this->assertSame(['rewarded' => false, 'reason' => 'daily_cap'], array_intersect_key($second, ['rewarded' => 1, 'reason' => 1]));

        $ad = $this->getJson($this->adUrl())->json('ad');
        $this->postJson($this->path($ad['start_url']), ['device_id' => '11111111-2222-4333-8444-555555555555'])->assertStatus(409);
        $this->postJson('/api/v1/rewarded/i/'.str_repeat('x', 43).'/complete', ['device_id' => self::DEVICE])->assertNotFound();
    }

    public function test_no_fill_cases(): void
    {
        // Banner campaigns never fill rewarded units...
        $this->campaign->update(['format' => Campaign::FORMAT_BANNER]);
        $this->get($this->adUrl())->assertNoContent();
        $this->campaign->update(['format' => Campaign::FORMAT_REWARDED]);

        // ...unapproved sites get nothing, unknown units 404.
        $this->unit->site->forceFill(['approval_status' => Site::STATUS_PENDING])->save();
        $this->getJson($this->adUrl())->assertNotFound();
        $this->getJson('/api/v1/rewarded/ru_doesnotexist00/ad?device_id='.self::DEVICE.'&platform=macos')->assertNotFound();
    }

    public function test_rewarded_ads_never_appear_in_banner_widgets(): void
    {
        $banner = Widget::factory()->create(['site_id' => $this->unit->site_id]);
        $this->get(route('ads.random', ['wid' => $banner->id]))->assertDontSee('sample.mp4');
        // A rewarded unit id cannot be used as a banner.
        $this->get(route('ads.random', ['wid' => $this->unit->id]))->assertDontSee('sample.mp4');
    }

    public function test_shortfall_still_rewards_the_player_and_pauses_the_campaign(): void
    {
        $this->advertiser->forceFill(['advertiser_balance' => 0])->save();
        $result = $this->watch();

        $this->assertTrue($result['rewarded']);
        $this->assertSame(0, $this->advertiser->fresh()->advertiser_balance);
        $this->assertSame(0, $this->publisher->fresh()->publisher_balance);
        $this->assertNotSame(Campaign::STATUS_ACTIVE, $this->campaign->fresh()->status);
    }

    public function test_mediation_requires_the_units_own_publisher_key(): void
    {
        $key = $this->publisher->rotateApiKey();
        $body = ['device_id' => self::DEVICE, 'platform' => 'macos', 'client_ip' => '81.2.69.142', 'user_agent' => 'Game/1'];
        $url = "/api/v1/mediation/rewarded/{$this->unit->public_key}/ad";

        $this->postJson($url, $body)->assertUnauthorized();
        $other = User::factory()->create()->rotateApiKey();
        $this->postJson($url, $body, ['Authorization' => "Bearer {$other}"])->assertNotFound();

        $res = $this->postJson($url, $body, ['Authorization' => "Bearer {$key}"])->assertOk();
        $this->assertSame('server', $res->json('source'));
        $imp = RewardedImpression::query()->sole();
        $this->assertTrue($imp->via_mediation);
        $this->assertSame('81.2.69.142', $imp->ip_address);

        // Direct SDK requests cannot claim another IP.
        $this->getJson($this->adUrl(['client_ip' => '81.2.69.142']))->assertOk();
        $this->assertSame('127.0.0.1', RewardedImpression::query()->latest('id')->first()->ip_address);
    }

    public function test_publisher_units_and_report_api(): void
    {
        $key = $this->publisher->rotateApiKey();
        Widget::factory()->create(['site_id' => $this->unit->site_id, 'name' => 'Footer']);
        $this->watch();

        $units = $this->getJson('/api/v1/publisher/units', ['Authorization' => "Bearer {$key}"])->assertOk()->json('units');
        $this->assertEqualsCanonicalizing(['rewarded', 'banner'], array_column($units, 'format'));
        $this->assertContains($this->unit->public_key, array_column($units, 'key'));

        $report = $this->getJson('/api/v1/publisher/report?date='.now('UTC')->toDateString(), ['Authorization' => "Bearer {$key}"])
            ->assertOk()->json('units.0');
        $this->assertSame(['key' => $this->unit->public_key, 'requests' => 1, 'fills' => 1, 'starts' => 1,
            'completions' => 1, 'clicks' => 0, 'revenue_micros' => 10_500, 'exchange_fills' => 0, 'credits_earned_micros' => 0], $report);

        // Another publisher sees none of it.
        $other = User::factory()->create()->rotateApiKey();
        $this->assertSame([], $this->getJson('/api/v1/publisher/units', ['Authorization' => "Bearer {$other}"])->json('units'));
    }

    public function test_cors_allows_game_webviews(): void
    {
        $this->call('OPTIONS', "/api/v1/rewarded/{$this->unit->public_key}/ad", server: [
            'HTTP_ORIGIN' => 'capacitor://localhost', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_advertiser_creates_rewarded_campaign_and_video_ad(): void
    {
        $this->actingAs($this->advertiser);
        $this->post(route('campaigns.store'), [
            'name' => 'Pirates launch', 'format' => 'rewarded', 'bid_amount' => '12.50', 'budget_amount' => '50',
            'start_mode' => 'immediately', 'end_mode' => 'never', 'country_mode' => 'all', 'device_mode' => 'all', 'os_mode' => 'all',
        ])->assertSessionHasNoErrors();
        $campaign = Campaign::query()->where('name', 'Pirates launch')->sole();
        $this->assertSame([Campaign::FORMAT_REWARDED, 12_500_000], [$campaign->format, $campaign->bid_cpm_micros]);

        $this->post(route('ads.store'), [
            'campaign_id' => $campaign->id, 'url' => 'https://apps.apple.com/app/id1', 'headline' => 'Sail the seas',
            'brand_name' => 'GreenRobot', 'media' => UploadedFile::fake()->create('trailer.mp4', 4096, 'video/mp4'),
            'duration_seconds' => 30, 'min_view_seconds' => 15, 'cta' => 'Play free',
            'url_windows' => 'https://apps.microsoft.com/detail/9N9DTX5N3690', 'url_android' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $ad = Ad::query()->where('campaign_id', $campaign->id)->sole();
        $this->assertSame(['rewarded', 'video', Ad::STATUS_PENDING], [$ad->format, $ad->media_kind, $ad->status]);
        $this->assertSame(['https://apps.microsoft.com/detail/9N9DTX5N3690', null], [$ad->url_windows, $ad->url_android]);
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee('https://apps.microsoft.com/detail/9N9DTX5N3690');
        Storage::disk(config('filesystems.default'))->assertExists($ad->media_path);

        // Bad uploads and timings are refused.
        $this->post(route('ads.store'), [
            'campaign_id' => $campaign->id, 'url' => 'javascript:alert(1)', 'headline' => 'x', 'brand_name' => 'y',
            'media' => UploadedFile::fake()->create('evil.php', 4, 'application/x-php'),
            'duration_seconds' => 10, 'min_view_seconds' => 20, 'url_windows' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['url', 'media', 'min_view_seconds', 'url_windows']);
    }

    public function test_publisher_creates_a_rewarded_unit(): void
    {
        $this->actingAs($this->publisher);
        $this->post(route('widgets.store'), [
            'sid' => $this->unit->site_id, 'name' => 'Extra lives', 'format' => 'rewarded',
            'reward_type' => 'lives', 'reward_amount' => 3, 'rewards_per_device_per_day' => 5,
            'callback_url' => 'https://api.mygame.com/rewards',
        ])->assertSessionHasNoErrors();

        $unit = Widget::query()->where('name', 'Extra lives')->sole();
        $this->assertTrue($unit->isRewarded());
        $this->get(route('widgets.show', $unit))->assertOk()->assertSee($unit->public_key)->assertSee('RewardedAd(unitID:', false);

        // Someone else cannot see the unit or its secret.
        $this->actingAs(User::factory()->create())->get(route('widgets.show', $unit))->assertForbidden();
    }

    public function test_callback_urls_on_private_addresses_are_rejected_when_saved(): void
    {
        $this->actingAs($this->publisher);
        foreach (['https://10.0.0.1/cb', 'https://db.internal/rewards', 'https://localhost/cb'] as $url) {
            $this->put(route('widgets.update', $this->unit), ['name' => 'Gold', 'callback_url' => $url])
                ->assertSessionHasErrors('callback_url');
        }
        $this->put(route('widgets.update', $this->unit), ['name' => 'Gold', 'callback_url' => 'https://api.mygame.example/rewards'])
            ->assertSessionHasNoErrors();
    }
}
