<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Click;
use App\Models\RewardedImpression;
use App\Models\User;

/**
 * Computes and persists a campaign's delivery status, and keeps the legacy
 * per-ad copies (ads.campaign_status, targeting columns) in sync.
 *
 * Called from the balance-change paths (clicks, deposits), from ad approval
 * and campaign edits, and daily by adnetwork:refresh-campaign-statuses.
 */
class CampaignStatus
{
    /**
     * Status the campaign should currently have.
     */
    public function determine(Campaign $campaign, ?User $advertiser = null): string
    {
        $advertiser ??= User::find($campaign->user_id);

        $ads = Ad::where('campaign_id', $campaign->id);

        if (! (clone $ads)->exists()) {
            return Campaign::STATUS_NO_ADS;
        }

        // Exchange campaigns spend credits, not money: no funds or budget checks.
        // Without credits they still run on the advertiser's own apps (see AdSelector).
        if ($campaign->usesCredits()) {
            return (clone $ads)->where('status', Ad::STATUS_APPROVED)->exists()
                ? Campaign::STATUS_ACTIVE
                : Campaign::STATUS_ADS_PENDING_REVIEW;
        }

        // Paused when the balance cannot cover the threshold or a single click.
        if (! $advertiser || $advertiser->advertiser_balance < max($this->lowBalanceThreshold(), (int) $campaign->bid_amount)) {
            return Campaign::STATUS_LOW_FUNDS;
        }

        if ($campaign->budget_amount > 0 && $this->spentToday($campaign) >= $campaign->budget_amount) {
            return Campaign::STATUS_REACHED_BUDGET;
        }

        if (! (clone $ads)->where('status', Ad::STATUS_APPROVED)->exists()) {
            return Campaign::STATUS_ADS_PENDING_REVIEW;
        }

        return Campaign::STATUS_ACTIVE;
    }

    /**
     * Recompute, save and propagate the status of one campaign.
     */
    public function refresh(Campaign $campaign, ?User $advertiser = null): string
    {
        $status = $this->determine($campaign, $advertiser);

        if ($campaign->status !== $status) {
            $campaign->forceFill(['status' => $status])->save();
        }

        $this->syncAds($campaign);

        return $status;
    }

    /**
     * Refresh every campaign owned by an advertiser (after balance changes).
     */
    public function refreshForAdvertiser(User|string $advertiser): void
    {
        $advertiser = $advertiser instanceof User ? $advertiser->fresh() : User::find($advertiser);

        if (! $advertiser) {
            return;
        }

        Campaign::where('user_id', $advertiser->id)
            ->each(fn (Campaign $campaign) => $this->refresh($campaign, $advertiser));
    }

    /**
     * Copy the campaign's status/targeting/bid onto its ads.
     */
    public function syncAds(Campaign $campaign): void
    {
        $values = ['campaign_status' => $campaign->status, 'campaign_enabled' => $campaign->enabled];

        foreach (Campaign::AD_SYNC_FIELDS as $field) {
            $values[$field] = $campaign->getAttribute($field);
        }

        Ad::where('campaign_id', $campaign->id)->update($values);
    }

    /**
     * Gross spend (cents) of the campaign today.
     */
    public function spentToday(Campaign $campaign): int
    {
        $clicks = (int) Click::where('campaign_id', $campaign->id)
            ->where('click_date', now()->toDateString())
            ->sum('cost');

        $rewardedMicros = (int) RewardedImpression::where('campaign_id', $campaign->id)
            ->where('completed_at', '>=', now()->startOfDay())
            ->sum('cost_micros');

        return $clicks + intdiv($rewardedMicros, AdAccounting::MICROS_PER_CENT);
    }

    public function lowBalanceThreshold(): int
    {
        return (int) config('adnetwork.low_balance_threshold_cents', 100);
    }
}
