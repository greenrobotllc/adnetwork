<?php

namespace Database\Seeders;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Database\Seeder;

/**
 * Demo data for local development only: an admin, an advertiser with an
 * approved ad and a publisher with an approved site + widget.
 * All demo accounts use the password "password".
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

        $publisher = User::factory()->create(['name' => 'Demo Publisher', 'email' => 'publisher@example.com']);
        $site = Site::factory()->for($publisher)->create(['name' => 'Demo site', 'url' => 'https://publisher.example']);
        Widget::factory()->for($site)->create(['user_id' => $publisher->id, 'name' => 'Demo leaderboard']);
    }
}
