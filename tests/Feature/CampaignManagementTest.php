<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampaignManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_advertiser_creates_campaign_with_targeting(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('campaigns.create'))->assertOk();

        $this->actingAs($user)->post(route('campaigns.store'), [
            'name' => 'Holiday',
            'bid_amount' => '0.35',
            'budget_amount' => '12.50',
            'start_mode' => 'immediately',
            'end_mode' => 'specific',
            'end_date' => now()->addMonth()->toDateString(),
            'country_mode' => 'include',
            'countries' => ['us', 'ca'],
            'device_mode' => 'specific',
            'devices' => ['mobile'],
            'os_mode' => 'specific',
            'operating_systems' => ['ios'],
        ])->assertRedirect();

        $campaign = Campaign::sole();
        $this->assertSame($user->id, $campaign->user_id);
        $this->assertSame(35, $campaign->bid_amount);
        $this->assertSame(1250, $campaign->budget_amount);
        $this->assertSame('us,ca', $campaign->countries);
        $this->assertFalse($campaign->all_countries);
        $this->assertFalse($campaign->desktop_enabled);
        $this->assertTrue($campaign->mobile_enabled);
        $this->assertTrue($campaign->ios_enabled);
        $this->assertFalse($campaign->android_enabled);
        $this->assertFalse($campaign->macos_enabled);
        $this->assertFalse($campaign->windows_enabled);
        $this->assertSame(Campaign::STATUS_NO_ADS, $campaign->status);

        $this->actingAs($user)->get(route('campaigns.index'))->assertOk()->assertSee('Holiday');
        $this->actingAs($user)->get(route('campaigns.settings', $campaign))->assertOk()->assertSee('0.35');
        $this->actingAs($user)->get(route('campaigns.show', $campaign))->assertOk();
        $this->actingAs($user)->get(route('campaigns.content', $campaign))->assertOk();
        $this->actingAs($user)->get(route('campaigns.targeting', $campaign))->assertOk();
    }

    public function test_campaign_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('campaigns.store'), [
            'name' => '',
            'bid_amount' => '-1',
            'budget_amount' => 'lots',
            'country_mode' => 'include',
            'countries' => ['zz', "us' OR '1"],
        ])->assertSessionHasErrors(['name', 'bid_amount', 'budget_amount', 'countries.0', 'countries.1']);

        $this->assertSame(0, Campaign::count());
    }

    public function test_ad_upload_is_validated_and_stored_on_default_disk(): void
    {
        Storage::fake('public');
        $user = User::factory()->withBalance(5000)->create();
        $campaign = Campaign::factory()->for($user)->create(['status' => Campaign::STATUS_NO_ADS]);

        $base = ['campaign_id' => $campaign->id, 'headline' => 'Great deal', 'brand_name' => 'ACME'];

        // javascript: URLs, SVG images and non-images are rejected.
        $this->actingAs($user)->post(route('ads.store'), $base + [
            'url' => 'javascript:alert(document.cookie)',
            'image' => UploadedFile::fake()->image('ad.png'),
        ])->assertSessionHasErrors('url');
        $this->actingAs($user)->post(route('ads.store'), $base + [
            'url' => 'https://acme.example',
            'image' => UploadedFile::fake()->createWithContent('ad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ])->assertSessionHasErrors('image');
        $this->actingAs($user)->post(route('ads.store'), $base + [
            'url' => 'https://acme.example',
            'image' => UploadedFile::fake()->create('ad.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('image');
        $this->actingAs($user)->post(route('ads.store'), $base + [
            'url' => 'https://acme.example',
            'image' => UploadedFile::fake()->image('huge.png')->size(5000),
        ])->assertSessionHasErrors('image');
        $this->assertSame(0, Ad::count());

        $this->actingAs($user)->post(route('ads.store'), $base + [
            'url' => 'https://acme.example',
            'image' => UploadedFile::fake()->image('ad.png', 80, 80),
            'status' => 'approved',
            'user_id' => User::factory()->create()->id,
        ])->assertRedirect(route('campaigns.content', $campaign));

        $ad = Ad::sole();
        $this->assertSame(Ad::STATUS_PENDING, $ad->status);
        $this->assertSame($user->id, $ad->user_id);
        Storage::disk('public')->assertExists($ad->image_url);
        $this->assertStringContainsString('/storage/images/', $ad->imageSrc());
        $this->assertSame(Campaign::STATUS_ADS_PENDING_REVIEW, $campaign->fresh()->status);
    }

    public function test_editing_an_ad_sends_it_back_to_review(): void
    {
        Storage::fake('public');
        $net = $this->adNetwork();

        $this->actingAs($net['advertiser'])->put(route('ads.update', $net['ad']), [
            'url' => 'https://changed.example',
            'headline' => 'Changed',
            'brand_name' => 'ACME',
            'status' => 'approved',
        ])->assertRedirect();

        $ad = $net['ad']->fresh();
        $this->assertSame('https://changed.example', $ad->url);
        $this->assertSame(Ad::STATUS_PENDING, $ad->status);
    }

    public function test_campaign_settings_propagate_to_ads(): void
    {
        $net = $this->adNetwork();

        $this->actingAs($net['advertiser'])->put(route('campaigns.update', $net['campaign']), [
            'name' => 'Updated',
            'bid_amount' => '0.50',
            'budget_amount' => '20',
            'country_mode' => 'include',
            'countries' => ['de'],
            'device_mode' => 'all',
        ])->assertRedirect();

        $ad = $net['ad']->fresh();
        $this->assertSame(50, $ad->bid_amount);
        $this->assertSame('de', $ad->countries);
        $this->assertFalse($ad->all_countries);
    }

    public function test_enable_toggle_and_targeting_mode(): void
    {
        $net = $this->adNetwork();
        $user = $net['advertiser'];

        $this->actingAs($user)->postJson(route('campaigns.disable', $net['campaign']))->assertOk()->assertJson(['enabled' => false]);
        $this->assertFalse($net['campaign']->fresh()->enabled);
        $this->assertFalse($net['ad']->fresh()->campaign_enabled);

        $this->actingAs($user)->postJson(route('ads.disable', $net['ad']))->assertOk();
        $this->assertFalse($net['ad']->fresh()->enabled);

        $this->actingAs($user)->post(route('campaigns.targeting.update', $net['campaign']), ['blacklist_or_targetonly' => 'targetonly'])
            ->assertRedirect(route('campaigns.targeting', $net['campaign']));
        $this->assertTrue($net['campaign']->fresh()->whitelist_only);
        $this->actingAs($user)->get(route('campaigns.targeting', $net['campaign']))->assertSee('Whitelist');

        // State changes are POST only now.
        $this->actingAs($user)->get(route('campaigns.targeting', [$net['campaign'], 'blacklist_or_targetonly' => 'blacklist']))->assertOk();
        $this->assertTrue($net['campaign']->fresh()->whitelist_only);
    }

    public function test_publisher_flow_pages_render(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('sites.store'), ['name' => 'My blog', 'url' => 'https://blog.example', 'platform' => 'web'])
            ->assertRedirect(route('sites.index'));
        $site = Site::sole();
        $this->assertSame(Site::STATUS_PENDING, $site->approval_status);

        $this->actingAs($user)->post(route('widgets.store'), ['sid' => $site->id, 'name' => 'Sidebar'])->assertRedirect();
        $widget = Widget::sole();
        $this->assertSame($user->id, $widget->user_id);

        foreach ([
            route('sites.index'), route('sites.show', $site), route('sites.settings', $site), route('sites.content', $site),
            route('sites.targeting', $site), route('widgets.index'), route('widgets.show', $widget), route('widgets.edit', $widget),
            route('home'), route('account'), route('sites.create'), route('widgets.create', ['sid' => $site->id]),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        $this->actingAs($user)->get(route('widgets.show', $widget))->assertSee(route('ads.random', ['wid' => $widget->id]), false);
    }

    public function test_ad_and_password_pages_render(): void
    {
        $net = $this->adNetwork();
        $user = $net['advertiser'];

        $this->actingAs($user)->get(route('ads.create', ['cid' => $net['campaign']->id]))->assertOk();
        $this->actingAs($user)->get(route('ads.edit', $net['ad']))->assertOk();
        $this->actingAs($user)->get(route('ads.show', $net['ad']))->assertOk()->assertSee($net['ad']->headline);

        auth()->logout();
        $this->get(route('password.request'))->assertOk();
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'x@example.com']))->assertOk()->assertSee('x@example.com');
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHas('status');
    }

    public function test_legacy_javascript_urls_are_never_rendered_as_links(): void
    {
        $net = $this->adNetwork();
        $net['ad']->forceFill(['url' => 'javascript:alert(1)'])->save();

        $this->actingAs($net['advertiser'])->get(route('ads.show', $net['ad']))
            ->assertOk()
            ->assertDontSee('href="javascript:alert(1)"', false);
    }

    public function test_reports_reject_malicious_date_parameters(): void
    {
        $user = User::factory()->create();
        $payload = '"><script>alert(1)</script>';

        $this->actingAs($user)->get(route('campaigns.index', ['start' => $payload, 'end' => $payload]))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
