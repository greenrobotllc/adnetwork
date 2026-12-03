<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Click;
use App\Models\DailyAdUnitReport;
use App\Models\DailyWidgetReport;
use App\Models\Site;
use App\Services\AdAccounting;
use App\Services\ClickOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Impression + click accounting end to end through the public endpoints.
 */
class AdServingTest extends TestCase
{
    use RefreshDatabase;

    public function test_impression_renders_creative_with_signed_click_url(): void
    {
        $net = $this->adNetwork();

        $response = $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->get(route('ads.random', ['wid' => $net['widget']->id]))
            ->assertOk()
            ->assertSee($net['ad']->headline)
            ->assertSee('rel="noopener noreferrer sponsored"', false);

        $clickUrl = $this->extractClickUrl($response->getContent());
        $this->assertStringContainsString('signature=', $clickUrl);
        $this->assertStringNotContainsString('url=', $clickUrl);

        $this->assertSame(1, (int) DailyAdUnitReport::sum('impressions'));
        $this->assertSame(1, (int) DailyWidgetReport::sum('impressions'));

        $report = DailyAdUnitReport::first();
        $this->assertSame($net['advertiser']->id, $report->advertiser_user_id);
        $this->assertSame($net['publisher']->id, $report->publisher_user_id);
    }

    public function test_ad_responses_stay_embeddable_cross_origin(): void
    {
        $net = $this->adNetwork();

        $response = $this->get(route('ads.random', ['wid' => $net['widget']->id]));

        $response->assertHeaderMissing('X-Frame-Options');
        $this->assertStringNotContainsString('frame-ancestors', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));

        // Stateless: no session / XSRF cookies handed to every visitor of every publisher.
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_mobile_template_for_phones(): void
    {
        $net = $this->adNetwork();

        $this->withHeader('User-Agent', self::IPHONE_UA)
            ->get(route('ads.random', ['wid' => $net['widget']->id]))
            ->assertOk()
            ->assertSee('width="30"', false);
    }

    public function test_unapproved_site_or_unknown_widget_serves_nothing(): void
    {
        $net = $this->adNetwork();
        $net['site']->forceFill(['approval_status' => Site::STATUS_PENDING])->save();

        $this->get(route('ads.random', ['wid' => $net['widget']->id]))->assertOk()->assertContent('');
        $this->get(route('ads.random', ['wid' => (string) Str::uuid()]))->assertOk()->assertContent('');
        $this->get(route('ads.random', ['wid' => "' OR 1=1 --"]))->assertOk()->assertContent('');
        $this->assertSame(0, DailyAdUnitReport::count());
    }

    public function test_click_debits_advertiser_and_credits_publisher_at_configured_share(): void
    {
        config(['adnetwork.publisher_revenue_share' => 0.5]);
        $net = $this->adNetwork(['bid_amount' => 25], advertiserBalance: 1000);

        $clickUrl = $this->serveAndGetClickUrl($net['widget']->id);

        $this->get($clickUrl)->assertRedirect('https://example.com/landing');

        $this->assertSame(1000 - 25, $net['advertiser']->fresh()->advertiser_balance);
        $this->assertSame(13, $net['publisher']->fresh()->publisher_balance); // round(25 * 0.5)
        $this->assertSame(0, $net['advertiser']->fresh()->publisher_balance);
        $this->assertSame(0, $net['publisher']->fresh()->advertiser_balance);

        $click = Click::sole();
        $this->assertSame(25, $click->cost);
        $this->assertSame(13, $click->publisher_revenue);
        $this->assertSame($net['advertiser']->id, $click->advertiser_user_id);
        $this->assertSame($net['publisher']->id, $click->publisher_user_id);

        $this->assertSame(25, (int) DailyAdUnitReport::sum('total_cost'));
        $this->assertSame(1, (int) DailyAdUnitReport::sum('clicks'));
        $this->assertSame(25, (int) DailyWidgetReport::sum('total_revenue'));
        $this->assertSame(1, (int) DailyWidgetReport::sum('clicks'));
    }

    public function test_default_share_is_seventy_percent(): void
    {
        $net = $this->adNetwork(['bid_amount' => 100]);

        $this->get($this->serveAndGetClickUrl($net['widget']->id))->assertRedirect();

        $this->assertSame(70, $net['publisher']->fresh()->publisher_balance);
        $this->assertSame(70, app(AdAccounting::class)->publisherShareOf(100));
    }

    public function test_unsigned_or_tampered_click_is_rejected_and_not_billed(): void
    {
        $net = $this->adNetwork();
        $params = ['aid' => $net['ad']->id, 'wid' => $net['widget']->id, 'imp' => (string) Str::uuid()];

        // Legacy unsigned link with an attacker supplied redirect target.
        $this->get(route('ads.click', $params + ['url' => 'https://evil.example']))->assertForbidden();

        // Valid signature, but a parameter was changed afterwards.
        $signed = URL::temporarySignedRoute('ads.click', now()->addHour(), $params);
        $other = $this->adNetwork();
        $this->get(str_replace($net['widget']->id, $other['widget']->id, $signed))->assertForbidden();

        // Expired link.
        $expired = URL::temporarySignedRoute('ads.click', now()->subMinute(), $params);
        $this->get($expired)->assertForbidden();

        $this->assertSame(0, Click::count());
        $this->assertSame(10_000, $net['advertiser']->fresh()->advertiser_balance);
    }

    public function test_click_never_redirects_to_a_request_supplied_url(): void
    {
        $net = $this->adNetwork();
        $clickUrl = $this->serveAndGetClickUrl($net['widget']->id);

        // Appending a url parameter breaks the signature.
        $this->get($clickUrl.'&url='.urlencode('https://evil.example'))->assertForbidden();

        $response = $this->get($clickUrl);
        $response->assertRedirect('https://example.com/landing');
        $this->assertStringNotContainsString('evil', (string) $response->headers->get('Location'));
    }

    public function test_same_impression_is_billed_once(): void
    {
        $net = $this->adNetwork(['bid_amount' => 10]);
        $clickUrl = $this->serveAndGetClickUrl($net['widget']->id);

        $this->get($clickUrl)->assertRedirect();
        $this->get($clickUrl)->assertRedirect();
        $this->get($clickUrl)->assertRedirect();

        $this->assertSame(1, Click::count());
        $this->assertSame(10_000 - 10, $net['advertiser']->fresh()->advertiser_balance);
        $this->assertSame(7, $net['publisher']->fresh()->publisher_balance);
    }

    public function test_repeat_clicks_from_same_ip_within_window_are_not_billed(): void
    {
        $net = $this->adNetwork(['bid_amount' => 10]);

        $this->get($this->serveAndGetClickUrl($net['widget']->id))->assertRedirect();
        $this->get($this->serveAndGetClickUrl($net['widget']->id))->assertRedirect();
        $this->assertSame(1, Click::count());

        // After the window a new impression can be billed again.
        $this->travel(config('adnetwork.click_dedupe_minutes') + 1)->minutes();
        $this->get($this->serveAndGetClickUrl($net['widget']->id))->assertRedirect();
        $this->assertSame(2, Click::count());

        // A different IP is billed independently.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->get($this->serveAndGetClickUrl($net['widget']->id))->assertRedirect();
        $this->assertSame(3, Click::count());
    }

    public function test_insufficient_funds_redirects_without_billing_and_pauses_campaign(): void
    {
        $net = $this->adNetwork(['bid_amount' => 500], advertiserBalance: 600);
        $clickUrl = $this->serveAndGetClickUrl($net['widget']->id);

        // Balance drops below the bid after the first click.
        $this->get($clickUrl)->assertRedirect('https://example.com/landing');
        $this->assertSame(100, $net['advertiser']->fresh()->advertiser_balance);
        $this->assertSame(Campaign::STATUS_LOW_FUNDS, $net['campaign']->fresh()->status);
        $this->assertSame(Campaign::STATUS_LOW_FUNDS, $net['ad']->fresh()->campaign_status);

        // Paused campaigns are no longer served.
        $this->get(route('ads.random', ['wid' => $net['widget']->id]))->assertContent('');

        // An outstanding signed link for the paused campaign is not billed.
        $outcome = app(AdAccounting::class)->recordClick($net['ad'], $net['widget'], (string) Str::uuid(), '198.51.100.1');
        $this->assertSame(ClickOutcome::Inactive, $outcome);
        $this->assertSame(1, Click::count());
    }

    public function test_daily_budget_pauses_campaign(): void
    {
        $net = $this->adNetwork(['bid_amount' => 50, 'budget_amount' => 100]);
        $accounting = app(AdAccounting::class);

        $this->assertSame(ClickOutcome::Billed, $accounting->recordClick($net['ad'], $net['widget'], (string) Str::uuid(), '198.51.100.1'));
        $this->assertSame(ClickOutcome::Billed, $accounting->recordClick($net['ad'], $net['widget'], (string) Str::uuid(), '198.51.100.2'));
        $this->assertSame(Campaign::STATUS_REACHED_BUDGET, $net['campaign']->fresh()->status);
        $this->assertSame(ClickOutcome::Inactive, $accounting->recordClick($net['ad'], $net['widget'], (string) Str::uuid(), '198.51.100.3'));
        $this->assertSame(10_000 - 100, $net['advertiser']->fresh()->advertiser_balance);

        // Next day the daily refresh re-activates it.
        $this->travel(1)->days();
        $this->artisan('adnetwork:refresh-campaign-statuses')->assertSuccessful();
        $this->assertSame(Campaign::STATUS_ACTIVE, $net['campaign']->fresh()->status);
    }

    public function test_weight_recalculation_command(): void
    {
        $net = $this->adNetwork(['bid_amount' => 20]);
        $this->get($this->serveAndGetClickUrl($net['widget']->id));

        $this->artisan('adnetwork:recalculate-weights')->assertSuccessful();

        $this->assertGreaterThanOrEqual(0.1, $net['ad']->fresh()->weight);
        $this->assertSame(20, (int) DailyAdUnitReport::sole()->avg_cpc);
        $this->assertSame(20000, (int) DailyAdUnitReport::sole()->rpm); // 20 cents / 1 impression * 1000
    }

    private function serveAndGetClickUrl(string $widgetId): string
    {
        $html = $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->get(route('ads.random', ['wid' => $widgetId]))
            ->assertOk()
            ->getContent();

        return $this->extractClickUrl($html);
    }

    private function extractClickUrl(string $html): string
    {
        $this->assertSame(1, preg_match('/href="([^"]+)"/', $html, $m), 'No click link in creative');

        return html_entity_decode($m[1]);
    }
}
