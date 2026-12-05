<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Site;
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
 *
 * Ad exchange (rewarded units only): paid campaigns are tried first; exchange
 * campaigns fill when nothing paid does ("backfill", the default), compete in
 * the same draw ("always"), or never ("off"), per the app's exchange_mode.
 * An exchange campaign qualifies on another member's app only while its
 * owner can pay for a view in credits; on the owner's own apps it always
 * qualifies (self-promotion is free).
 */
class AdSelector
{
    /** Upper bound on candidates considered for the weighted draw. */
    public const CANDIDATE_LIMIT = 500;

    public function __construct(private readonly ExchangeCredits $credits) {}

    /**
     * @param  callable(): float|null  $random  returns a float in (0,1]; injectable for tests
     */
    public function select(Widget $widget, DeviceContext $device, ?string $country, ?callable $random = null, bool $exchange = true): ?Ad
    {
        foreach ($this->tiers($widget, $exchange) as $funding) {
            $candidates = $this->eligible($widget, $device, $country, $funding)
                ->limit(self::CANDIDATE_LIMIT)
                ->get();

            if ($candidates->isNotEmpty()) {
                return $this->weightedPick($candidates, $random);
            }
        }

        return null;
    }

    /**
     * Funding pools to draw from, in order: the first pool with a candidate wins.
     *
     * @return list<list<string>>
     */
    public function tiers(Widget $widget, bool $exchange = true): array
    {
        // Paid ads off (ADNETWORK_PAID_ADS): no cash campaign serves anywhere, only the exchange.
        if (! config('adnetwork.paid_ads')) {
            return $widget->isRewarded() && $exchange && ($widget->site?->exchange_mode ?? Site::EXCHANGE_BACKFILL) !== Site::EXCHANGE_OFF
                ? [[Campaign::FUNDING_CREDITS]]
                : [];
        }

        if (! $widget->isRewarded() || ! $exchange) {
            return [[Campaign::FUNDING_CASH]];
        }

        return match ($widget->site?->exchange_mode ?? Site::EXCHANGE_BACKFILL) {
            Site::EXCHANGE_OFF => [[Campaign::FUNDING_CASH]],
            Site::EXCHANGE_ALWAYS => [[Campaign::FUNDING_CASH, Campaign::FUNDING_CREDITS]],
            default => [[Campaign::FUNDING_CASH], [Campaign::FUNDING_CREDITS]],
        };
    }

    /**
     * Query for every ad eligible to be shown in the widget.
     *
     * @param  list<string>  $funding  campaign funding pools to include
     * @return Builder<Ad>
     */
    public function eligible(Widget $widget, DeviceContext $device, ?string $country, array $funding = [Campaign::FUNDING_CASH]): Builder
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
            $query->whereNotNull('ads.media_path');
        }

        $this->applyFunding($query, $widget, $funding);
        $this->applyDeviceTargeting($query, $device);
        $this->applyCountryTargeting($query, $country);

        return $query;
    }

    /**
     * @param  list<string>  $funding
     */
    private function applyFunding(Builder $query, Widget $widget, array $funding): void
    {
        // Exchange campaigns are rewarded only.
        if (! $widget->isRewarded()) {
            $funding = array_values(array_intersect($funding, [Campaign::FUNDING_CASH]));
        }
        $ownerId = $widget->site?->user_id ?? $widget->user_id;
        $price = $this->credits->pricePerViewMicros();

        $query->where(function (Builder $q) use ($funding, $widget, $ownerId, $price) {
            // Matches nothing when no pool is given.
            $q->whereRaw('1 = 0');

            if (in_array(Campaign::FUNDING_CASH, $funding, true)) {
                $q->orWhere(fn (Builder $cash) => $cash
                    ->where('campaigns.funding', Campaign::FUNDING_CASH)
                    ->when($widget->isRewarded(), fn (Builder $r) => $r->where('campaigns.bid_cpm_micros', '>', 0)));
            }

            if (in_array(Campaign::FUNDING_CREDITS, $funding, true)) {
                $q->orWhere(fn (Builder $credits) => $credits
                    ->where('campaigns.funding', Campaign::FUNDING_CREDITS)
                    ->where(fn (Builder $who) => $who
                        ->where('campaigns.user_id', $ownerId)
                        ->orWhereIn('campaigns.user_id', fn (QueryBuilder $u) => $u->select('id')->from('users')
                            ->where('exchange_credit_micros', '>=', $price))));
            }
        });
    }

    private function applyDeviceTargeting(Builder $query, DeviceContext $device): void
    {
        $column = match ($device->type) {
            DeviceContext::TABLET => 'campaigns.tablet_enabled',
            DeviceContext::MOBILE => 'campaigns.mobile_enabled',
            default => 'campaigns.desktop_enabled',
        };

        $query->where($column, true);

        // Desktops of unknown OS (Linux, web without a user agent) are not
        // OS-filtered, as before Mac and Windows became targetable.
        if ($device->type === DeviceContext::DESKTOP && ! in_array($device->os, [DeviceContext::OS_MACOS, DeviceContext::OS_WINDOWS], true)) {
            return;
        }

        $query->where(function (Builder $q) use ($device) {
            $q->where('campaigns.all_operating_systems', true);

            match ($device->os) {
                DeviceContext::OS_IOS => $q->orWhere('campaigns.ios_enabled', true),
                DeviceContext::OS_ANDROID => $q->orWhere('campaigns.android_enabled', true),
                DeviceContext::OS_MACOS => $q->orWhere('campaigns.macos_enabled', true),
                DeviceContext::OS_WINDOWS => $q->orWhere('campaigns.windows_enabled', true),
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
