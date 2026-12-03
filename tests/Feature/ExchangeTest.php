<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\CreditAdjustment;
use App\Models\RewardedImpression;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use App\Services\AdSelector;
use App\Services\CampaignStatus;
use App\Services\ExchangeCredits;
use App\Support\DeviceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ad exchange: paid ads first, then exchange ads paid in credits; members'
 * exchange campaigns run free on their own apps.
 */
class ExchangeTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = '4b4f6e0c-8c55-4a3c-9a43-6a1b2c3d4e5f';

    private const CREDIT = 1_000_000;

    private User $publisher;

    private Site $site;

    private Widget $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));

        $this->publisher = User::factory()->create();
        $this->site = Site::factory()->for($this->publisher)->create(['platform' => 'macos']);
        $this->unit = Widget::factory()->rewarded(50, 'gold')->create(['site_id' => $this->site->id, 'user_id' => $this->publisher->id]);
    }

    private function exchangeAd(User $owner, string $headline = 'Exchange'): Ad
    {
        $campaign = Campaign::factory()->exchange()->for($owner)->create();

        return Ad::factory()->rewarded()->create(['campaign_id' => $campaign->id, 'user_id' => $owner->id, 'headline' => $headline]);
    }

    private function paidAd(string $headline = 'Paid'): Ad
    {
        $advertiser = User::factory()->withBalance(10_000)->create();
        $campaign = Campaign::factory()->rewarded(15.0)->for($advertiser)->create();

        return Ad::factory()->rewarded()->create(['campaign_id' => $campaign->id, 'user_id' => $advertiser->id, 'headline' => $headline]);
    }

    private function member(float $credits = 0): User
    {
        return User::factory()->create(['exchange_credit_micros' => (int) round($credits * self::CREDIT)]);
    }

    private function fetch(?Widget $unit = null): ?array
    {
        $unit ??= $this->unit;
        $res = $this->getJson("/api/v1/rewarded/{$unit->public_key}/ad?".http_build_query(['device_id' => self::DEVICE, 'platform' => 'macos']));

        return $res->status() === 204 ? null : $res->assertOk()->json('ad');
    }

    private function watch(array $ad): array
    {
        $path = fn (string $url) => parse_url($url, PHP_URL_PATH);
        $this->postJson($path($ad['start_url']), ['device_id' => self::DEVICE])->assertNoContent();
        $this->travel(16)->seconds();

        return $this->postJson($path($ad['complete_url']), ['device_id' => self::DEVICE])->json();
    }

    public function test_paid_ads_fill_before_exchange_ads_by_default(): void
    {
        $this->exchangeAd($this->member(10));
        $this->paidAd('Paid');

        foreach (range(1, 5) as $i) {
            $ad = $this->fetch();
            $this->assertSame('Paid', $ad['headline']);
            $this->assertFalse($ad['exchange']);
        }
    }

    public function test_exchange_view_moves_credits_from_advertiser_to_publisher(): void
    {
        $advertiser = $this->member(10);
        $this->exchangeAd($advertiser);

        $ad = $this->fetch();
        $this->assertTrue($ad['exchange']);
        $this->assertTrue($this->watch($ad)['rewarded']);

        $this->assertSame(9 * self::CREDIT, $advertiser->fresh()->exchange_credit_micros);
        $this->assertSame(800_000, $this->publisher->fresh()->exchange_credit_micros);
        // No money moves.
        $this->assertSame([0, 0], [$this->publisher->fresh()->publisher_balance, $this->publisher->fresh()->publisher_micros_pending]);

        $imp = RewardedImpression::query()->sole();
        $this->assertSame([RewardedImpression::FUNDING_CREDITS, self::CREDIT, 800_000, 0], [$imp->funding, $imp->credit_micros, $imp->publisher_credit_micros, $imp->cost_micros]);

        $row = \DB::table('rewarded_daily_reports')->where('ad_id', $imp->ad_id)->first();
        $this->assertSame([1, 1, self::CREDIT, 800_000, 0], [(int) $row->fills, (int) $row->exchange_fills, (int) $row->credits_spent_micros, (int) $row->credits_earned_micros, (int) $row->publisher_micros]);
    }

    public function test_campaign_without_credits_only_runs_on_its_owners_apps_for_free(): void
    {
        $broke = $this->member(0);
        $this->exchangeAd($broke, 'Mine');

        // Not on someone else's app.
        $this->assertNull($this->fetch());

        // On the owner's own app: free cross-promotion.
        $ownSite = Site::factory()->for($broke)->create(['platform' => 'macos']);
        $ownUnit = Widget::factory()->rewarded()->create(['site_id' => $ownSite->id, 'user_id' => $broke->id]);
        $ad = $this->fetch($ownUnit);
        $this->assertSame('Mine', $ad['headline']);
        $this->assertTrue($ad['exchange']);
        $this->assertTrue($this->watch($ad)['rewarded']);

        $imp = RewardedImpression::query()->sole();
        $this->assertSame([RewardedImpression::FUNDING_SELF, 0, 0], [$imp->funding, $imp->credit_micros, $imp->publisher_credit_micros]);
        $this->assertSame(0, $broke->fresh()->exchange_credit_micros);
    }

    public function test_own_exchange_campaign_is_free_on_own_apps_even_with_credits(): void
    {
        $this->publisher->forceFill(['exchange_credit_micros' => 5 * self::CREDIT])->save();
        $this->exchangeAd($this->publisher);

        $this->assertTrue($this->watch($this->fetch())['rewarded']);
        $this->assertSame(5 * self::CREDIT, $this->publisher->fresh()->exchange_credit_micros);
        $this->assertSame(RewardedImpression::FUNDING_SELF, RewardedImpression::query()->sole()->funding);
    }

    public function test_exchange_off_serves_paid_ads_only(): void
    {
        $this->site->update(['exchange_mode' => Site::EXCHANGE_OFF]);
        $this->exchangeAd($this->member(10));
        $this->exchangeAd($this->publisher);

        $this->assertNull($this->fetch());
    }

    public function test_mediation_gets_exchange_ads_only_when_the_adserver_asks(): void
    {
        $this->exchangeAd($this->member(10));
        $key = $this->publisher->rotateApiKey();
        $body = ['device_id' => self::DEVICE, 'platform' => 'macos'];
        $url = "/api/v1/mediation/rewarded/{$this->unit->public_key}/ad";

        // An adserver that predates the exchange sends no flag: paid ads only, so its waterfall carries on.
        $this->postJson($url, $body, ['Authorization' => "Bearer {$key}"])->assertNoContent();
        $this->postJson($url, $body + ['exchange' => false], ['Authorization' => "Bearer {$key}"])->assertNoContent();
        $this->postJson($url, $body + ['exchange' => true], ['Authorization' => "Bearer {$key}"])
            ->assertOk()->assertJsonPath('ad.exchange', true);

        // A game asking the network directly gets exchange ads unless it opts out.
        $this->assertNotNull($this->fetch());
        $this->getJson("/api/v1/rewarded/{$this->unit->public_key}/ad?".http_build_query($body + ['exchange' => 0]))->assertNoContent();
    }

    public function test_failed_starter_grant_leaves_the_site_pending(): void
    {
        $admin = User::factory()->admin()->create();
        $site = Site::factory()->pending()->for($this->member())->create();
        $this->mock(ExchangeCredits::class, fn ($m) => $m->shouldReceive('grantStarter')->andThrow(new \RuntimeException('db down')));

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(route('admin.sites.approve', $site));
            $this->fail('expected the grant to fail');
        } catch (\RuntimeException) {
        }
        $this->assertSame(Site::STATUS_PENDING, $site->fresh()->approval_status);
    }

    public function test_admin_member_list_is_searchable_and_paginated(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Aaron Admin']);
        User::factory()->count(55)->create();
        $needle = User::factory()->create(['name' => 'Zed Needle', 'email' => 'zed@example.com']);

        $this->actingAs($admin)->get(route('admin.index'))->assertOk()->assertSee('Page 1 of 2')->assertDontSee('Zed Needle');
        $this->actingAs($admin)->get(route('admin.index', ['members_page' => 2]))->assertOk()->assertSee('Zed Needle');
        $this->actingAs($admin)->get(route('admin.index', ['member' => 'zed@']))->assertOk()->assertSee('Zed Needle')->assertDontSee('Page 1 of');
        $this->actingAs($admin)->get(route('admin.index', ['member' => '100%']))->assertOk()->assertSee('No member matches.');
    }

    public function test_exchange_always_puts_both_pools_in_one_draw(): void
    {
        $this->site->update(['exchange_mode' => Site::EXCHANGE_ALWAYS]);
        $this->exchangeAd($this->member(100), 'Exchange');
        $this->paidAd('Paid');

        $seen = [];
        foreach (range(1, 40) as $i) {
            // A fresh device each time: one device may only ask 30 times a minute.
            $query = http_build_query(['device_id' => (string) Str::uuid(), 'platform' => 'macos']);
            $seen[$this->getJson("/api/v1/rewarded/{$this->unit->public_key}/ad?{$query}")->assertOk()->json('ad.headline')] = true;
        }
        // Equal weights: missing either in 40 draws has odds of about 2 in 10^12.
        $seen = array_keys($seen);
        sort($seen);
        $this->assertSame(['Exchange', 'Paid'], $seen);
    }

    public function test_credits_running_out_after_the_fill_still_rewards_the_player(): void
    {
        $advertiser = $this->member(1);
        $this->exchangeAd($advertiser);
        $ad = $this->fetch();
        $advertiser->forceFill(['exchange_credit_micros' => 0])->save();

        $this->assertTrue($this->watch($ad)['rewarded']);
        $this->assertSame([0, 0], [$advertiser->fresh()->exchange_credit_micros, $this->publisher->fresh()->exchange_credit_micros]);
        $this->assertSame(0, RewardedImpression::query()->sole()->credit_micros);
    }

    public function test_exchange_campaigns_are_never_paused_for_money(): void
    {
        $owner = $this->member(0);
        $ad = $this->exchangeAd($owner);
        $this->assertSame(Campaign::STATUS_ACTIVE, app(CampaignStatus::class)->refresh($ad->campaign));

        $ad->forceFill(['status' => Ad::STATUS_PENDING])->save();
        $this->assertSame(Campaign::STATUS_ADS_PENDING_REVIEW, app(CampaignStatus::class)->refresh($ad->campaign->fresh()));
    }

    public function test_banner_units_never_get_exchange_ads(): void
    {
        $banner = Widget::factory()->create(['site_id' => $this->site->id, 'user_id' => $this->publisher->id]);
        $campaign = Campaign::factory()->exchange()->for($this->member(10))->create(['format' => Campaign::FORMAT_BANNER]);
        Ad::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $campaign->user_id]);

        $this->assertSame([['cash']], app(AdSelector::class)->tiers($banner));
        $this->assertSame(0, app(AdSelector::class)->eligible($banner, DeviceContext::desktop(), null, ['cash', 'credits'])->count());
    }

    public function test_creating_an_exchange_campaign(): void
    {
        $user = $this->member();
        $base = ['name' => 'Cross-promo', 'start_mode' => 'immediately', 'end_mode' => 'never', 'country_mode' => 'all', 'device_mode' => 'all', 'os_mode' => 'all'];

        $this->actingAs($user)->post(route('campaigns.store'), $base + ['format' => 'banner', 'funding' => 'credits'])
            ->assertSessionHasErrors('funding');

        $this->actingAs($user)->post(route('campaigns.store'), $base + ['format' => 'rewarded', 'funding' => 'credits'])
            ->assertSessionHasNoErrors();
        $campaign = Campaign::query()->sole();
        $this->assertSame([Campaign::FUNDING_CREDITS, 0, 0, 0], [$campaign->funding, $campaign->bid_amount, $campaign->bid_cpm_micros, $campaign->budget_amount]);

        // Editing keeps the funding and needs no bid.
        $this->actingAs($user)->put(route('campaigns.update', $campaign), array_merge($base, ['name' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame(['Renamed', Campaign::FUNDING_CREDITS], [$campaign->fresh()->name, $campaign->fresh()->funding]);

        // A cash campaign still needs a bid.
        $this->actingAs($user)->post(route('campaigns.store'), $base + ['format' => 'rewarded'])->assertSessionHasErrors(['bid_amount', 'budget_amount']);
    }

    public function test_app_exchange_mode_is_validated_and_saved(): void
    {
        $data = ['name' => 'My Game', 'url' => 'https://game.example.com', 'platform' => 'macos'];

        $this->actingAs($this->publisher)->put(route('sites.update', $this->site), $data + ['exchange_mode' => 'sometimes'])->assertSessionHasErrors('exchange_mode');
        $this->actingAs($this->publisher)->put(route('sites.update', $this->site), $data + ['exchange_mode' => Site::EXCHANGE_ALWAYS])->assertSessionHasNoErrors();
        $this->assertSame(Site::EXCHANGE_ALWAYS, $this->site->fresh()->exchange_mode);
    }

    public function test_starter_credits_are_granted_once_on_first_approval(): void
    {
        $admin = User::factory()->admin()->create();
        $member = $this->member();
        $first = Site::factory()->pending()->for($member)->create();
        $second = Site::factory()->pending()->for($member)->create();

        $this->actingAs($admin)->post(route('admin.sites.approve', $first))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.sites.approve', $second))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.sites.reset', $first));
        $this->actingAs($admin)->post(route('admin.sites.approve', $first));

        $this->assertSame(100 * self::CREDIT, $member->fresh()->exchange_credit_micros);
        $this->assertSame(1, CreditAdjustment::where('user_id', $member->id)->where('reason', CreditAdjustment::REASON_STARTER)->count());
    }

    public function test_admin_grants_and_revokes_credits(): void
    {
        $admin = User::factory()->admin()->create();
        $member = $this->member(2);

        $this->actingAs($member)->post(route('admin.users.credits', $member), ['credits' => 1000])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.users.credits', $member), ['credits' => 50, 'note' => 'Launch'])->assertRedirect();
        $this->assertSame(52 * self::CREDIT, $member->fresh()->exchange_credit_micros);

        // A revocation stops at zero.
        $this->actingAs($admin)->post(route('admin.users.credits', $member), ['credits' => -500])->assertRedirect();
        $this->assertSame(0, $member->fresh()->exchange_credit_micros);

        $this->assertSame([50 * self::CREDIT, -52 * self::CREDIT], CreditAdjustment::where('user_id', $member->id)->orderBy('id')->pluck('amount_micros')->all());
        $this->assertSame($admin->id, CreditAdjustment::where('user_id', $member->id)->value('admin_user_id'));
    }

    public function test_publisher_report_api_includes_exchange_numbers(): void
    {
        $this->exchangeAd($this->member(10));
        $this->watch($this->fetch());
        $key = $this->publisher->rotateApiKey();

        $report = $this->getJson('/api/v1/publisher/report?date='.now('UTC')->toDateString(), ['Authorization' => "Bearer {$key}"])
            ->assertOk()->json('units.0');
        $this->assertSame([1, 1, 0, 800_000], [$report['fills'], $report['exchange_fills'], $report['revenue_micros'], $report['credits_earned_micros']]);

        $this->getJson('/api/v1/publisher/me', ['Authorization' => "Bearer {$key}"])
            ->assertOk()->assertJsonPath('exchange.credit_micros', 800_000);
    }

    public function test_pages_show_credits(): void
    {
        $this->publisher->forceFill(['exchange_credit_micros' => 12_800_000])->save();
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->publisher)->get(route('account'))->assertOk()->assertSee('12.8 credits')->assertSee('Exchange Credits: 12.8');
        $this->actingAs($this->publisher)->get(route('sites.settings', $this->site))->assertOk()->assertSee('Ad exchange');
        $this->actingAs($this->publisher)->get(route('campaigns.create'))->assertOk()->assertSee('Exchange credits');
        $this->actingAs($admin)->get(route('admin.index'))->assertOk()->assertSee('Exchange credits')->assertSee($this->publisher->name);
    }
}
