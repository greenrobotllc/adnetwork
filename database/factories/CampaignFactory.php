<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to an active, untargeted campaign bidding 10 cents per click
 * with a $10 daily budget.
 *
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withBalance(10_000),
            'name' => fake()->catchPhrase(),
            'bid_amount' => 10,
            'budget_amount' => 1000,
            'bid_range_low' => 10,
            'bid_range_high' => 10,
            'start_date' => now()->subDay(),
            'end_date' => null,
            'all_countries' => true,
            'countries' => 'all',
            'all_devices' => true,
            'desktop_enabled' => true,
            'mobile_enabled' => true,
            'tablet_enabled' => true,
            'all_operating_systems' => true,
            'android_enabled' => true,
            'ios_enabled' => true,
            'macos_enabled' => true,
            'windows_enabled' => true,
            'enabled' => true,
            'whitelist_only' => false,
            'status' => Campaign::STATUS_ACTIVE,
        ];
    }

    /**
     * @param  list<string>  $codes
     */
    public function countries(array $codes): static
    {
        return $this->state(fn () => ['all_countries' => false, 'countries' => implode(',', $codes)]);
    }

    /**
     * @param  list<'desktop'|'mobile'|'tablet'>  $devices
     * @param  list<'android'|'ios'|'macos'|'windows'>|null  $operatingSystems  null = all
     */
    public function devices(array $devices, ?array $operatingSystems = null): static
    {
        return $this->state(fn () => [
            'all_devices' => false,
            'desktop_enabled' => in_array('desktop', $devices, true),
            'mobile_enabled' => in_array('mobile', $devices, true),
            'tablet_enabled' => in_array('tablet', $devices, true),
            'all_operating_systems' => $operatingSystems === null,
            'android_enabled' => $operatingSystems === null || in_array('android', $operatingSystems, true),
            'ios_enabled' => $operatingSystems === null || in_array('ios', $operatingSystems, true),
            'macos_enabled' => $operatingSystems === null || in_array('macos', $operatingSystems, true),
            'windows_enabled' => $operatingSystems === null || in_array('windows', $operatingSystems, true),
        ]);
    }

    public function whitelistOnly(): static
    {
        return $this->state(fn () => ['whitelist_only' => true]);
    }

    /** Rewarded exchange campaign, paid in exchange credits. */
    public function exchange(): static
    {
        return $this->state(fn () => [
            'format' => Campaign::FORMAT_REWARDED,
            'funding' => Campaign::FUNDING_CREDITS,
            'bid_cpm_micros' => 0,
            'bid_amount' => 0,
            'budget_amount' => 0,
        ]);
    }

    /** Rewarded campaign bidding $cpmDollars per 1000 completed views. */
    public function rewarded(float $cpmDollars = 20.0): static
    {
        return $this->state(fn () => [
            'format' => Campaign::FORMAT_REWARDED,
            'bid_cpm_micros' => (int) round($cpmDollars * 1_000_000),
            'bid_amount' => (int) round($cpmDollars * 100),
        ]);
    }
}
