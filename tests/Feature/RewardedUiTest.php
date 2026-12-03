<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RewardedUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_explains_all_three_audiences(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Advertisers')->assertSee('Publishers')->assertSee('Game developers')
            ->assertSee('70%');
    }

    public function test_low_balance_notice_is_only_for_advertisers(): void
    {
        $publisher = User::factory()->create();
        $this->actingAs($publisher)->get(route('home'))->assertOk()->assertDontSee('Low account balance');

        $advertiser = User::factory()->create();
        Campaign::factory()->for($advertiser)->create();
        $this->actingAs($advertiser)->get(route('home'))->assertSee('Low account balance');
    }

    public function test_publisher_pages_show_rewarded_units_and_numbers(): void
    {
        Storage::fake(config('filesystems.default'));
        $publisher = User::factory()->create();
        $site = Site::factory()->for($publisher)->create(['platform' => 'macos', 'name' => 'Pirates']);
        $unit = Widget::factory()->rewarded()->create(['site_id' => $site->id]);
        $advertiser = User::factory()->withBalance(10_000)->create();
        $campaign = Campaign::factory()->rewarded(20.0)->for($advertiser)->create();
        Ad::factory()->rewarded()->create(['campaign_id' => $campaign->id, 'user_id' => $advertiser->id]);

        // One completed view: $20 CPM = 20,000 micros, publisher 14,000.
        $device = '4b4f6e0c-8c55-4a3c-9a43-6a1b2c3d4e5f';
        $ad = $this->getJson("/api/v1/rewarded/{$unit->public_key}/ad?device_id={$device}&platform=macos")->json('ad');
        $this->postJson(parse_url($ad['start_url'], PHP_URL_PATH), ['device_id' => $device]);
        $this->travel(20)->seconds();
        $this->postJson(parse_url($ad['complete_url'], PHP_URL_PATH), ['device_id' => $device])->assertOk();

        $this->actingAs($publisher);
        $this->get(route('sites.content', $site))->assertOk()
            ->assertSee('Rewarded')->assertSee($unit->public_key)->assertSee('$0.01');
        $this->get(route('sites.show', $site))->assertOk()
            ->assertSee('Rewarded ads, daily')->assertSee('$14.00'); // publisher eCPM: 70% of the $20 bid
        $this->get(route('home'))->assertSee('Completed rewarded views: <strong>1</strong>', false);
        $this->get(route('widgets.show', $unit))->assertOk()
            ->assertSee('Through your GreenRobot adserver')->assertDontSee('Ad unit ID:');

        $this->actingAs($advertiser)->get(route('campaigns.index'))->assertOk()
            ->assertSee('$20.00')->assertSee('CPM')->assertSee('$0.02');
    }

    public function test_demo_seed_includes_a_rewarded_game_setup(): void
    {
        Storage::fake(config('filesystems.default'));
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Widget::query()->where('format', Widget::FORMAT_REWARDED)->exists());
        $this->assertTrue(Campaign::query()->where('format', Campaign::FORMAT_REWARDED)->exists());
        Storage::disk(config('filesystems.default'))->assertExists('creatives/rewarded-demo.mp4');
    }
}
