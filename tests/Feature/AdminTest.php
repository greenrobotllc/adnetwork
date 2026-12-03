<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admins_cannot_reach_admin(): void
    {
        $user = User::factory()->create();
        $ad = Ad::factory()->pending()->create();
        $site = Site::factory()->pending()->create();

        $this->actingAs($user)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.ads.approve', $ad))->assertForbidden();
        $this->actingAs($user)->post(route('admin.sites.approve', $site))->assertForbidden();
        $this->post(route('admin.ads.approve', $ad))->assertForbidden();

        auth()->logout();
        $this->post(route('admin.ads.approve', $ad))->assertRedirect(route('login'));

        $this->assertSame(Ad::STATUS_PENDING, $ad->fresh()->status);
        $this->assertSame(Site::STATUS_PENDING, $site->fresh()->approval_status);
    }

    public function test_admin_actions_are_not_available_over_get(): void
    {
        $admin = User::factory()->admin()->create();
        $ad = Ad::factory()->pending()->create();

        $this->actingAs($admin)->get('/admin/ads/'.$ad->id.'/approve')->assertMethodNotAllowed();
        $this->actingAs($admin)->get('/admin/'.$ad->id.'/approve')->assertNotFound();
        $this->assertSame(Ad::STATUS_PENDING, $ad->fresh()->status);
    }

    public function test_admin_reviews_ads_and_sites(): void
    {
        $admin = User::factory()->admin()->create();
        $campaign = Campaign::factory()->create(['status' => Campaign::STATUS_ADS_PENDING_REVIEW]);
        $ad = Ad::factory()->for($campaign)->pending()->create(['headline' => '<script>alert(1)</script>']);
        $site = Site::factory()->pending()->create();

        $this->actingAs($admin)->get(route('admin.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        $this->actingAs($admin)->post(route('admin.ads.approve', $ad))->assertRedirect(route('admin.index'));
        $this->assertSame(Ad::STATUS_APPROVED, $ad->fresh()->status);
        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->fresh()->status);
        $this->assertSame(Campaign::STATUS_ACTIVE, $ad->fresh()->campaign_status);

        $this->actingAs($admin)->post(route('admin.ads.deny', $ad));
        $this->assertSame(Ad::STATUS_DENIED, $ad->fresh()->status);
        $this->assertSame(Campaign::STATUS_ADS_PENDING_REVIEW, $campaign->fresh()->status);

        $this->actingAs($admin)->post(route('admin.sites.approve', $site));
        $this->assertSame(Site::STATUS_APPROVED, $site->fresh()->approval_status);
        $this->actingAs($admin)->post(route('admin.sites.reset', $site));
        $this->assertSame(Site::STATUS_PENDING, $site->fresh()->approval_status);
    }

    public function test_make_admin_command(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('adnetwork:make-admin', ['email' => 'boss@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);
        $this->actingAs($user->fresh())->get(route('admin.index'))->assertOk();

        $this->artisan('adnetwork:make-admin', ['email' => 'boss@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);

        $this->artisan('adnetwork:make-admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
