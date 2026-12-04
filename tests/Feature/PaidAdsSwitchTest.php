<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Deposit;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use App\Services\AdAccounting;
use App\Services\AdSelector;
use App\Services\ClickOutcome;
use App\Support\DeviceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADNETWORK_PAID_ADS=false: the network runs on the ad exchange alone. */
class PaidAdsSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['adnetwork.paid_ads' => false]);
        $this->user = User::factory()->create(['exchange_credit_micros' => 12_500_000]);
    }

    public function test_pages_show_credits_not_money(): void
    {
        $this->actingAs($this->user)->get(route('account'))->assertOk()
            ->assertDontSee('Fund Advertiser Account')->assertSee('Exchange Credits: 12.5');
        $this->actingAs($this->user)->get(route('home'))->assertOk()
            ->assertDontSee('Advertiser Balance')->assertDontSee('Available balance')->assertDontSee('Unpaid earnings')
            ->assertSee('create an exchange campaign');
        $this->actingAs($this->user)->get(route('campaigns.create'))->assertOk()
            ->assertDontSee('Money (USD)')->assertDontSee('Daily Budget')->assertSee('paid with exchange credits');
    }

    public function test_deposits_are_refused(): void
    {
        $this->actingAs($this->user)->post(route('deposits.store'), ['amount' => 20])->assertNotFound();
        $this->assertSame(0, Deposit::count());
    }

    public function test_new_campaigns_are_rewarded_exchange_campaigns_whatever_is_posted(): void
    {
        $this->actingAs($this->user)->post(route('campaigns.store'), [
            'name' => 'Promo', 'format' => 'banner', 'funding' => 'cash', 'bid_amount' => 1, 'budget_amount' => 10,
            'start_mode' => 'immediately', 'end_mode' => 'never', 'country_mode' => 'all', 'device_mode' => 'all', 'os_mode' => 'all',
        ])->assertSessionHasNoErrors();

        $campaign = Campaign::query()->sole();
        $this->assertSame([Campaign::FORMAT_REWARDED, Campaign::FUNDING_CREDITS, 0], [$campaign->format, $campaign->funding, $campaign->bid_amount]);
    }

    public function test_no_money_moves_while_off(): void
    {
        $publisher = User::factory()->create();
        $site = Site::factory()->for($publisher)->create();
        $rewarded = Widget::factory()->rewarded()->create(['site_id' => $site->id, 'user_id' => $publisher->id]);
        $banner = Widget::factory()->create(['site_id' => $site->id, 'user_id' => $publisher->id]);
        $advertiser = User::factory()->withBalance(10_000)->create();
        $cash = Campaign::factory()->rewarded(15.0)->for($advertiser)->create();
        Ad::factory()->rewarded()->create(['campaign_id' => $cash->id, 'user_id' => $advertiser->id, 'headline' => 'Paid']);
        $cashBanner = Campaign::factory()->for($advertiser)->create();
        $bannerAd = Ad::factory()->create(['campaign_id' => $cashBanner->id, 'user_id' => $advertiser->id]);
        $selector = app(AdSelector::class);
        $desktop = DeviceContext::desktop();

        // Cash campaigns serve nowhere; an exchange campaign still does.
        $this->assertNull($selector->select($rewarded, $desktop, null));
        $this->assertNull($selector->select($banner, $desktop, null));
        $exchange = Campaign::factory()->exchange()->for(User::factory()->create(['exchange_credit_micros' => 5_000_000]))->create();
        Ad::factory()->rewarded()->create(['campaign_id' => $exchange->id, 'user_id' => $exchange->user_id, 'headline' => 'Exchange']);
        $this->assertSame('Exchange', $selector->select($rewarded, $desktop, null)?->headline);

        // A click on an ad shown before the switch is not billed.
        $this->assertSame(ClickOutcome::Inactive, app(AdAccounting::class)->recordClick($bannerAd, $banner, 'imp-1', '203.0.113.9'));
        $this->assertSame([10_000, 0], [$advertiser->fresh()->advertiser_balance, $publisher->fresh()->publisher_balance]);

        // Back on: the cash campaign serves again.
        config(['adnetwork.paid_ads' => true]);
        $this->assertNotNull($selector->select($banner, $desktop, null));
    }

    public function test_switching_back_on_shows_money_again(): void
    {
        config(['adnetwork.paid_ads' => true]);

        $this->actingAs($this->user)->get(route('account'))->assertOk()->assertSee('Fund Advertiser Account');
        $this->actingAs($this->user)->get(route('campaigns.create'))->assertOk()->assertSee('Money (USD)');
    }
}
