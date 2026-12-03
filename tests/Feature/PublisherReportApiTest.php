<?php

namespace Tests\Feature;

use App\Models\DailyWidgetReport;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublisherReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $publisher;

    private string $key;

    private Widget $widget;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publisher = User::factory()->create();
        $this->key = $this->publisher->rotateApiKey();

        $site = Site::factory()->for($this->publisher)->create(['name' => '=HYPERLINK("x")']);
        $this->widget = Widget::factory()->for($site)->create(['user_id' => $this->publisher->id, 'name' => 'Leaderboard']);

        DailyWidgetReport::create([
            'report_date' => '2026-11-30', 'widget_id' => $this->widget->id, 'publisher_user_id' => $this->publisher->id,
            'site_id' => $site->id, 'impressions' => 100, 'clicks' => 3, 'total_revenue' => 1000,
        ]);

        // Another publisher's data must never leak.
        $other = User::factory()->create();
        $otherSite = Site::factory()->for($other)->create();
        $otherWidget = Widget::factory()->for($otherSite)->create(['user_id' => $other->id, 'name' => 'Other widget']);
        DailyWidgetReport::create([
            'report_date' => '2026-11-30', 'widget_id' => $otherWidget->id, 'publisher_user_id' => $other->id,
            'site_id' => $otherSite->id, 'impressions' => 5, 'clicks' => 1, 'total_revenue' => 50,
        ]);
    }

    public function test_api_key_is_stored_hashed(): void
    {
        $stored = $this->publisher->fresh()->api_key;

        $this->assertNotSame($this->key, $stored);
        $this->assertSame(hash('sha256', $this->key), $stored);
    }

    public function test_bearer_token_returns_csv_for_own_widgets_only(): void
    {
        $response = $this->withToken($this->key)->get('/api/publisher_reports?date=2026-11-30');

        $response->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        $lines = array_values(array_filter(explode("\n", $response->getContent())));
        $this->assertSame('report_date,widget_id,widget_name,site_id,site_name,platform,impressions,clicks,revenue', $lines[0]);
        $this->assertCount(2, $lines);
        $row = str_getcsv($lines[1], escape: '');
        $this->assertSame(['2026-11-30', $this->widget->id, 'Leaderboard'], array_slice($row, 0, 3));
        $this->assertSame("'=HYPERLINK(\"x\")", $row[4]); // formula injection neutralised
        $this->assertSame(['100', '3', '7.00'], array_slice($row, 6)); // 70% of $10.00
        $this->assertStringNotContainsString('Other widget', $response->getContent());
    }

    public function test_legacy_query_parameters_still_work(): void
    {
        $this->get('/api/publisher_reports?'.http_build_query([
            'user_id' => $this->publisher->id,
            'publisher_api_key' => $this->key,
            'date' => '2026-11-30',
        ]))->assertOk()->assertSee('Leaderboard');
    }

    public function test_invalid_credentials_are_rejected_uniformly(): void
    {
        $this->get('/api/publisher_reports?date=2026-11-30')->assertUnauthorized();
        $this->withToken('wrong')->get('/api/publisher_reports?date=2026-11-30')->assertUnauthorized();

        $other = User::factory()->create();
        // Right key, wrong user id.
        $this->get('/api/publisher_reports?'.http_build_query(['user_id' => $other->id, 'publisher_api_key' => $this->key, 'date' => '2026-11-30']))
            ->assertUnauthorized();
        // Unknown / malformed user id gives the same answer (no enumeration, no 404).
        $this->get('/api/publisher_reports?'.http_build_query(['user_id' => 'nope', 'publisher_api_key' => $this->key, 'date' => '2026-11-30']))
            ->assertUnauthorized();
        $this->get('/api/publisher_reports?'.http_build_query(['user_id' => '00000000-0000-0000-0000-000000000000', 'publisher_api_key' => 'x', 'date' => '2026-11-30']))
            ->assertUnauthorized();
    }

    public function test_date_is_required(): void
    {
        $this->withToken($this->key)->get('/api/publisher_reports')->assertStatus(422);
        $this->withToken($this->key)->get('/api/publisher_reports?date=yesterday')->assertStatus(422);
    }

    public function test_api_is_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->withToken('wrong')->get('/api/publisher_reports?date=2026-11-30');
        }

        $this->withToken($this->key)->get('/api/publisher_reports?date=2026-11-30')->assertStatus(429);
    }

    public function test_key_can_be_rotated_from_account_page(): void
    {
        $this->actingAs($this->publisher)
            ->post(route('account.api-key'))
            ->assertRedirect(route('account'))
            ->assertSessionHas('api_key');

        $newKey = session('api_key');
        $this->assertNotSame($this->key, $newKey);

        $this->actingAs($this->publisher)->get(route('account'))->assertOk()->assertSee($newKey);

        auth()->logout();
        $this->withToken($this->key)->get('/api/publisher_reports?date=2026-11-30')->assertUnauthorized();
        $this->withToken($newKey)->get('/api/publisher_reports?date=2026-11-30')->assertOk();
    }
}
