<?php

namespace Database\Factories;

use App\Models\Ad;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Approved ad; targeting columns are copied from its campaign.
 *
 * @extends Factory<Ad>
 */
class AdFactory extends Factory
{
    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'url' => 'https://example.com/landing',
            'headline' => fake()->sentence(4),
            'brand_name' => fake()->company(),
            'image_url' => 'images/sample.png',
            'status' => Ad::STATUS_APPROVED,
            'enabled' => true,
            'weight' => 1.0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Ad $ad) {
            $campaign = Campaign::find($ad->campaign_id);
            $ad->user_id ??= $campaign->user_id;
            $ad->fillFromCampaign($campaign);
        });
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => Ad::STATUS_PENDING]);
    }

    /** Rewarded video creative (pair with Campaign::factory()->rewarded()). */
    public function rewarded(): static
    {
        return $this->state(fn () => [
            'format' => Campaign::FORMAT_REWARDED,
            'media_path' => 'creatives/sample.mp4',
            'media_type' => 'video/mp4',
            'media_kind' => 'video',
            'duration_seconds' => 30,
            'min_view_seconds' => 15,
            'cta' => 'Play free',
        ]);
    }
}
