<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Block;
use App\Models\Campaign;
use App\Models\CampaignBlock;
use App\Models\Site;
use App\Models\TargetOnly;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every resource must only be reachable by its owner (IDOR protection).
 */
class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $intruder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->intruder = User::factory()->create();
    }

    public function test_campaigns_are_private(): void
    {
        $campaign = Campaign::factory()->for($this->owner)->create(['name' => 'Secret campaign']);

        $this->actingAs($this->owner)->get(route('campaigns.show', $campaign))->assertOk();

        $this->actingAs($this->intruder);
        $this->get(route('campaigns.show', $campaign))->assertForbidden();
        $this->get(route('campaigns.settings', $campaign))->assertForbidden();
        $this->get(route('campaigns.content', $campaign))->assertForbidden();
        $this->get(route('campaigns.targeting', $campaign))->assertForbidden();
        $this->post(route('campaigns.targeting.update', $campaign), ['blacklist_or_targetonly' => 'targetonly'])->assertForbidden();
        $this->post(route('campaigns.disable', $campaign))->assertForbidden();
        $this->put(route('campaigns.update', $campaign), $this->campaignPayload(['name' => 'Hijacked']))->assertForbidden();

        $this->get(route('campaigns.index'))->assertOk()->assertDontSee('Secret campaign');

        $campaign->refresh();
        $this->assertSame('Secret campaign', $campaign->name);
        $this->assertTrue($campaign->enabled);
        $this->assertFalse($campaign->whitelist_only);
    }

    public function test_campaign_update_ignores_mass_assigned_system_fields(): void
    {
        $campaign = Campaign::factory()->for($this->owner)->create(['status' => Campaign::STATUS_NO_ADS]);

        $this->actingAs($this->owner)
            ->put(route('campaigns.update', $campaign), $this->campaignPayload([
                'user_id' => $this->intruder->id,
                'status' => Campaign::STATUS_ACTIVE,
                'id' => 'not-an-id',
            ]))
            ->assertRedirect(route('campaigns.settings', $campaign));

        $campaign->refresh();
        $this->assertSame($this->owner->id, $campaign->user_id);
        $this->assertSame(Campaign::STATUS_NO_ADS, $campaign->status);
        $this->assertSame(25, $campaign->bid_amount);
        $this->assertSame(500, $campaign->budget_amount);
    }

    public function test_ads_are_private(): void
    {
        Storage::fake('public');
        $campaign = Campaign::factory()->for($this->owner)->create();
        $ad = Ad::factory()->for($campaign)->create(['user_id' => $this->owner->id]);

        $this->actingAs($this->intruder);
        $this->get(route('ads.show', $ad))->assertForbidden();
        $this->get(route('ads.edit', $ad))->assertForbidden();
        $this->put(route('ads.update', $ad), ['url' => 'https://evil.test', 'headline' => 'Pwned', 'brand_name' => 'Evil'])->assertForbidden();
        $this->post(route('ads.disable', $ad))->assertForbidden();
        $this->delete(route('ads.destroy', $ad))->assertForbidden();

        // Cannot attach a new ad to somebody else's campaign either.
        $this->get(route('ads.create', ['cid' => $campaign->id]))->assertForbidden();
        $this->post(route('ads.store'), [
            'campaign_id' => $campaign->id,
            'url' => 'https://evil.test',
            'headline' => 'Pwned ad',
            'brand_name' => 'Evil',
            'image' => UploadedFile::fake()->image('ad.png', 80, 80),
        ])->assertForbidden();

        $this->assertDatabaseHas('ads', ['id' => $ad->id, 'headline' => $ad->headline]);
        $this->assertSame(1, Ad::count());
    }

    public function test_sites_are_private_and_cannot_self_approve(): void
    {
        $site = Site::factory()->for($this->owner)->pending()->create(['name' => 'Owner site']);

        $this->actingAs($this->intruder);
        $this->get(route('sites.show', $site))->assertForbidden();
        $this->get(route('sites.settings', $site))->assertForbidden();
        $this->get(route('sites.content', $site))->assertForbidden();
        $this->get(route('sites.targeting', $site))->assertForbidden();
        $this->put(route('sites.update', $site), ['name' => 'Mine now', 'url' => 'https://x.test', 'platform' => 'web'])->assertForbidden();
        $this->delete(route('sites.destroy', $site))->assertForbidden();
        $this->get(route('sites.index'))->assertDontSee('Owner site');

        $this->actingAs($this->owner)
            ->put(route('sites.update', $site), [
                'name' => 'Renamed',
                'url' => $site->url,
                'platform' => 'web',
                'approval_status' => 'approved',
                'user_id' => $this->intruder->id,
            ])->assertRedirect(route('sites.index'));

        $site->refresh();
        $this->assertSame('Renamed', $site->name);
        $this->assertSame(Site::STATUS_PENDING, $site->approval_status);
        $this->assertSame($this->owner->id, $site->user_id);
    }

    public function test_changing_an_approved_site_url_requires_reapproval(): void
    {
        $site = Site::factory()->for($this->owner)->create();

        $this->actingAs($this->owner)->put(route('sites.update', $site), [
            'name' => $site->name, 'url' => 'https://different.example', 'platform' => 'web',
        ]);

        $this->assertSame(Site::STATUS_PENDING, $site->fresh()->approval_status);
    }

    public function test_widgets_are_private(): void
    {
        $site = Site::factory()->for($this->owner)->create();
        $widget = Widget::factory()->for($site)->create(['user_id' => $this->owner->id]);

        $this->actingAs($this->intruder);
        $this->get(route('widgets.show', $widget))->assertForbidden();
        $this->get(route('widgets.edit', $widget))->assertForbidden();
        $this->put(route('widgets.update', $widget), ['name' => 'Hijacked'])->assertForbidden();
        $this->delete(route('widgets.destroy', $widget))->assertForbidden();

        // Cannot create a widget on another publisher's site.
        $this->get(route('widgets.create', ['sid' => $site->id]))->assertForbidden();
        $this->post(route('widgets.store'), ['sid' => $site->id, 'name' => 'Parasite'])->assertForbidden();
        $this->assertSame(1, Widget::count());

        $this->actingAs($this->owner)->get(route('widgets.show', $widget))->assertOk()->assertSee($widget->id);
    }

    public function test_blocks_and_targeting_lists_are_owner_only(): void
    {
        $site = Site::factory()->for($this->owner)->create();
        $campaign = Campaign::factory()->for($this->owner)->create();
        $otherCampaign = Campaign::factory()->create();
        $otherSite = Site::factory()->create();

        $this->actingAs($this->intruder);
        $this->post(route('blocks.store'), ['site_id' => $site->id, 'campaign_id' => $otherCampaign->id])->assertForbidden();
        $this->post(route('campaign_blocks.store'), ['campaign_id' => $campaign->id, 'site_id' => $otherSite->id])->assertForbidden();
        $this->post(route('targetonly.store'), ['campaign_id' => $campaign->id, 'site_id' => $otherSite->id])->assertForbidden();

        $block = Block::create(['site_id' => $site->id, 'campaign_id' => $otherCampaign->id]);
        $campaignBlock = CampaignBlock::create(['campaign_id' => $campaign->id, 'site_id' => $otherSite->id]);
        $targetOnly = TargetOnly::create(['campaign_id' => $campaign->id, 'site_id' => $otherSite->id]);

        $this->delete(route('blocks.destroy', $block))->assertForbidden();
        $this->delete(route('campaign_blocks.destroy', $campaignBlock))->assertForbidden();
        $this->delete(route('targetonly.destroy', $targetOnly))->assertForbidden();
        $this->assertSame(1, Block::count());
        $this->assertSame(1, CampaignBlock::count());
        $this->assertSame(1, TargetOnly::count());

        // Guests are redirected to login (these routes used to be public).
        auth()->logout();
        $this->delete(route('blocks.destroy', $block))->assertRedirect(route('login'));

        // Owners can manage their own lists.
        $this->actingAs($this->owner);
        $this->delete(route('blocks.destroy', $block))->assertRedirect(route('sites.targeting', $site));
        $this->post(route('campaign_blocks.store'), ['campaign_id' => $campaign->id, 'site_id' => $site->id])
            ->assertRedirect(route('campaigns.targeting', $campaign));
        $this->assertSame(2, CampaignBlock::count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function campaignPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Spring sale',
            'bid_amount' => '0.25',
            'budget_amount' => '5.00',
            'start_mode' => 'immediately',
            'end_mode' => 'never',
            'country_mode' => 'all',
            'device_mode' => 'all',
            'os_mode' => 'all',
        ], $overrides);
    }
}
