<?php

namespace Database\Seeders;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo data for local development only: an admin, an advertiser with an
 * approved banner ad and an approved rewarded video campaign, and a publisher
 * with an approved web site + banner widget and a macOS game + rewarded unit.
 * All demo accounts use the password "password".
 *
 * DEMO_PUBLISHER_API_KEY (optional) sets the publisher's API key, so a local
 * adserver can be connected without copying it from the UI
 * (ad-stack/scripts/dev.sh does this).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Demo seed data is only created when APP_ENV is local or testing.');

            return;
        }

        User::factory()->admin()->create(['name' => 'Admin', 'email' => 'admin@example.com']);

        $advertiser = User::factory()->withBalance(5000)->create(['name' => 'Demo Advertiser', 'email' => 'advertiser@example.com']);
        $campaign = Campaign::factory()->for($advertiser)->create(['name' => 'Demo campaign']);
        Ad::factory()->for($campaign)->create([
            'user_id' => $advertiser->id,
            'headline' => 'Liberty Ad Network demo ad',
            'url' => 'https://example.com',
        ]);

        // Rewarded: a $15 CPM campaign with a short video creative.
        $media = Storage::disk(config('filesystems.default'))
            ->putFileAs('creatives', database_path('seeders/demo/rewarded-demo.mp4'), 'rewarded-demo.mp4');
        $rewarded = Campaign::factory()->rewarded(15.0)->for($advertiser)->create(['name' => 'Demo rewarded campaign']);
        Ad::factory()->rewarded()->for($rewarded)->create([
            'user_id' => $advertiser->id,
            'headline' => 'Demo rewarded video',
            'brand_name' => 'Demo Advertiser',
            'body' => 'A six-second sample creative from the demo seeder.',
            'url' => 'https://example.com',
            'image_url' => null,
            'media_path' => $media,
            'duration_seconds' => 6,
            'min_view_seconds' => 5,
        ]);

        $publisher = User::factory()->create(['name' => 'Demo Publisher', 'email' => 'publisher@example.com']);
        $site = Site::factory()->for($publisher)->create(['name' => 'Demo site', 'url' => 'https://publisher.example']);
        Widget::factory()->for($site)->create(['user_id' => $publisher->id, 'name' => 'Demo leaderboard']);

        $game = Site::factory()->for($publisher)->create(['name' => 'Demo Mac game', 'url' => 'https://apps.apple.com/app/id0', 'platform' => 'macos']);
        $unit = Widget::factory()->rewarded(50, 'coins')->create(['site_id' => $game->id, 'name' => 'Extra coins']);

        if ($key = env('DEMO_PUBLISHER_API_KEY')) {
            $publisher->forceFill(['api_key' => User::hashApiKey($key)])->save();
        }

        $this->command?->info("Rewarded unit key: {$unit->public_key}");
    }
}
