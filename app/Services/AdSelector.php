<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Widget;
use App\Support\DeviceContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Picks the ad to show in a widget.
 *
 * Eligibility (all must hold):
 *  - ad is approved and enabled; its campaign is enabled, "active" and
 *    inside its start/end dates;
 *  - the site owner has not blocked the campaign (blocks table);
 *  - the advertiser has not blacklisted the site (campaign_blocks);
 *  - whitelist-only campaigns only run on sites listed in target_onlies;
 *  - device/OS targeting matches the request;
 *  - country targeting matches (unknown country => only "all countries").
 *
 * Among eligible ads one is chosen at random, weighted by ads.weight (see
 * the adnetwork:recalculate-weights command).
 */
class AdSelector
{
    /** Upper bound on candidates considered for the weighted draw. */
    public const CANDIDATE_LIMIT = 500;

    /**
     * @param  callable(): float|null  $random  returns a float in (0,1]; injectable for tests
     */
    public function select(Widget $widget, DeviceContext $device, ?string $country, ?callable $random = null): ?Ad
    {
        $candidates = $this->eligible($widget, $device, $country)
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        return $this->weightedPick($candidates, $random);
    }

    /**
     * Query for every ad eligible to be shown in the widget.
     *
     * @return Builder<Ad>
     */
    public function eligible(Widget $widget, DeviceContext $device, ?string $country): Builder
    {
        $siteId = $widget->site_id;
        $now = now();

        $query = Ad::query()
            ->select('ads.*')
            ->join('campaigns', 'campaigns.id', '=', 'ads.campaign_id')
            ->where('ads.status', Ad::STATUS_APPROVED)
            ->where('ads.enabled', true)
            ->where('campaigns.enabled', true)
            ->where('campaigns.status', Campaign::STATUS_ACTIVE)
            // Banner widgets get banner campaigns; rewarded units get rewarded ones.
            ->where('campaigns.format', $widget->format ?: Campaign::FORMAT_BANNER)
            ->where('campaigns.start_date', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('campaigns.end_date')->orWhere('campaigns.end_date', '>=', $now))
            // Publisher blocked this campaign on the site.
            ->whereNotIn('ads.campaign_id', fn (QueryBuilder $q) => $q->select('campaign_id')->from('blocks')->where('site_id', $siteId))
            // Advertiser blacklisted this site.
            ->whereNotIn('ads.campaign_id', fn (QueryBuilder $q) => $q->select('campaign_id')->from('campaign_blocks')->where('site_id', $siteId))
            // Whitelist-only campaigns must list the site.
            ->where(fn (Builder $q) => $q
                ->where('campaigns.whitelist_only', false)
                ->orWhereIn('ads.campaign_id', fn (QueryBuilder $sub) => $sub->select('campaign_id')->from('target_onlies')->where('site_id', $siteId)));

        if ($widget->isRewarded()) {
            $query->whereNotNull('ads.media_path')->where('campaigns.bid_cpm_micros', '>', 0);
        }

        $this->applyDeviceTargeting($query, $device);
        $this->applyCountryTargeting($query, $country);

        return $query;
    }

    private function applyDeviceTargeting(Builder $query, DeviceContext $device): void
    {
        $column = match ($device->type) {
            DeviceContext::TABLET => 'campaigns.tablet_enabled',
            DeviceContext::MOBILE => 'campaigns.mobile_enabled',
            default => 'campaigns.desktop_enabled',
        };

        $query->where($column, true);

        if ($device->type === DeviceContext::DESKTOP) {
            return;
        }

        $query->where(function (Builder $q) use ($device) {
            $q->where('campaigns.all_operating_systems', true);

            match ($device->os) {
                DeviceContext::OS_IOS => $q->orWhere('campaigns.ios_enabled', true),
                DeviceContext::OS_ANDROID => $q->orWhere('campaigns.android_enabled', true),
                default => null,
            };
        });
    }

    private function applyCountryTargeting(Builder $query, ?string $country): void
    {
        $country = $country !== null && preg_match('/^[a-z]{2}$/', $country) ? $country : null;

        $query->where(function (Builder $q) use ($country) {
            $q->where('campaigns.all_countries', true);

            if ($country === null) {
                return;
            }

            // countries is a comma separated list such as "us,ca,gb".
            $q->orWhere(fn (Builder $c) => $c
                ->where('campaigns.countries', $country)
                ->orWhere('campaigns.countries', 'like', $country.',%')
                ->orWhere('campaigns.countries', 'like', '%,'.$country)
                ->orWhere('campaigns.countries', 'like', '%,'.$country.',%'));
        });
    }

    /**
     * Weighted random choice (Efraimidis-Spirakis): highest u^(1/w) wins.
     *
     * @param  Collection<int, Ad>  $candidates
     */
    private function weightedPick(Collection $candidates, ?callable $random): ?Ad
    {
        if ($candidates->isEmpty()) {
            return null;
        }

        $random ??= static fn (): float => random_int(1, PHP_INT_MAX) / PHP_INT_MAX;

        $best = null;
        $bestKey = -1.0;

        foreach ($candidates as $ad) {
            $weight = max((float) $ad->weight, 0.0001);
            $key = $random() ** (1 / $weight);

            if ($key > $bestKey) {
                $bestKey = $key;
                $best = $ad;
            }
        }

        return $best;
    }
}
