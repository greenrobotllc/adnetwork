<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Campaign;
use App\Models\Click;
use App\Models\DailyAdUnitReport;
use App\Models\DailyWidgetReport;
use App\Models\Deposit;
use App\Models\RewardedImpression;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * All money movement lives here. Amounts are integer cents.
 *
 *  - Advertiser = campaign owner: advertiser_balance is debited per click.
 *  - Publisher  = owner of the widget's site: publisher_balance is credited
 *    publisherShareOf(cost) per click (config adnetwork.publisher_revenue_share).
 *  - Deposits credit advertiser_balance exactly once.
 *  - Rewarded completions are priced in micros (bid_cpm_micros / 1000); whole
 *    cents move between balances and the sub-cent remainder is carried in
 *    users.advertiser_micros_pending / publisher_micros_pending, so nothing is
 *    lost to rounding.
 */
class AdAccounting
{
    public function __construct(private readonly CampaignStatus $campaignStatus) {}

    public function publisherShare(): float
    {
        return min(1.0, max(0.0, (float) config('adnetwork.publisher_revenue_share', 0.70)));
    }

    /**
     * Publisher's cut of a gross amount in cents.
     */
    public function publisherShareOf(int|float|string|null $grossCents): int
    {
        return (int) round(((float) $grossCents) * $this->publisherShare());
    }

    /**
     * Count an ad impression in the daily reports.
     */
    public function recordImpression(Ad $ad, Widget $widget): void
    {
        $site = $widget->site;
        $date = now()->toDateString();

        $adReport = DailyAdUnitReport::firstOrCreate(
            ['ad_unit_id' => $ad->id, 'report_date' => $date, 'publisher_widget_id' => $widget->id],
            [
                'campaign_id' => $ad->campaign_id,
                'site_id' => $widget->site_id,
                'advertiser_user_id' => $ad->campaign->user_id,
                'publisher_user_id' => $site->user_id,
                'impressions' => 0,
                'clicks' => 0,
                'total_cost' => 0,
            ],
        );
        DailyAdUnitReport::whereKey($adReport->id)->increment('impressions');

        $widgetReport = $this->widgetReport($widget, $site->user_id, $date);
        DailyWidgetReport::whereKey($widgetReport->id)->increment('impressions');
    }

    /**
     * Bill a click: debit the advertiser, credit the publisher, record it.
     * Idempotent per impression id; a repeat click from the same IP on the
     * same ad/widget inside the dedupe window is not billed either.
     */
    public function recordClick(Ad $ad, Widget $widget, string $impressionId, ?string $ipAddress): ClickOutcome
    {
        // Paid ads off: no money moves (a click on an ad shown before the switch is redirected, not billed).
        if (! config('adnetwork.paid_ads')) {
            return ClickOutcome::Inactive;
        }

        try {
            [$outcome, $campaign, $advertiserId] = DB::transaction(
                fn () => $this->billClick($ad, $widget, $impressionId, $ipAddress)
            );
        } catch (UniqueConstraintViolationException) {
            return ClickOutcome::Duplicate;
        }

        // Pause/resume campaigns affected by the new balance or spend.
        if ($campaign && in_array($outcome, [ClickOutcome::Billed, ClickOutcome::InsufficientFunds, ClickOutcome::BudgetReached], true)) {
            $advertiser = User::find($advertiserId);

            if ($outcome === ClickOutcome::InsufficientFunds
                || ($advertiser && $advertiser->advertiser_balance < $this->campaignStatus->lowBalanceThreshold())) {
                $this->campaignStatus->refreshForAdvertiser($advertiserId);
            } else {
                $this->campaignStatus->refresh($campaign->fresh(), $advertiser);
            }
        }

        return $outcome;
    }

    /**
     * @return array{0: ClickOutcome, 1: Campaign|null, 2: string|null}
     */
    private function billClick(Ad $ad, Widget $widget, string $impressionId, ?string $ipAddress): array
    {
        /** @var Campaign|null $campaign */
        $campaign = Campaign::whereKey($ad->campaign_id)->lockForUpdate()->first();

        if (! $campaign) {
            return [ClickOutcome::Inactive, null, null];
        }

        if (Click::where('impression_id', $impressionId)->exists()) {
            return [ClickOutcome::Duplicate, $campaign, $campaign->user_id];
        }

        $window = (int) config('adnetwork.click_dedupe_minutes', 60);
        if ($ipAddress && $window > 0 && Click::where('ad_id', $ad->id)
            ->where('widget_id', $widget->id)
            ->where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subMinutes($window))
            ->exists()) {
            return [ClickOutcome::Duplicate, $campaign, $campaign->user_id];
        }

        if (! $campaign->enabled || $campaign->status !== Campaign::STATUS_ACTIVE
            || $ad->status !== Ad::STATUS_APPROVED || ! $ad->enabled || $campaign->bid_amount <= 0) {
            return [ClickOutcome::Inactive, $campaign, $campaign->user_id];
        }

        $site = $widget->site;
        $advertiserId = $campaign->user_id;
        $publisherId = $site->user_id;

        // Lock both balances in a stable order to avoid deadlocks.
        $users = User::whereIn('id', array_unique([$advertiserId, $publisherId]))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $advertiser = $users->get($advertiserId);
        $publisher = $users->get($publisherId);

        if (! $advertiser || ! $publisher) {
            return [ClickOutcome::Inactive, $campaign, $advertiserId];
        }

        $cost = (int) $campaign->bid_amount;

        if ($advertiser->advertiser_balance < $cost) {
            return [ClickOutcome::InsufficientFunds, $campaign, $advertiserId];
        }

        if ($campaign->budget_amount > 0 && $this->campaignStatus->spentToday($campaign) >= $campaign->budget_amount) {
            return [ClickOutcome::BudgetReached, $campaign, $advertiserId];
        }

        $publisherRevenue = $this->publisherShareOf($cost);
        $date = now()->toDateString();

        Click::create([
            'impression_id' => $impressionId,
            'ad_id' => $ad->id,
            'widget_id' => $widget->id,
            'campaign_id' => $campaign->id,
            'cost' => $cost,
            'publisher_revenue' => $publisherRevenue,
            'ip_address' => (string) $ipAddress,
            'click_date' => $date,
            'advertiser_user_id' => $advertiserId,
            'publisher_user_id' => $publisherId,
        ]);

        User::whereKey($advertiserId)->decrement('advertiser_balance', $cost);
        User::whereKey($publisherId)->increment('publisher_balance', $publisherRevenue);

        $adReport = DailyAdUnitReport::firstOrCreate(
            ['ad_unit_id' => $ad->id, 'report_date' => $date, 'publisher_widget_id' => $widget->id],
            [
                'campaign_id' => $campaign->id,
                'site_id' => $site->id,
                'advertiser_user_id' => $advertiserId,
                'publisher_user_id' => $publisherId,
                'impressions' => 0,
                'clicks' => 0,
                'total_cost' => 0,
            ],
        );
        DailyAdUnitReport::whereKey($adReport->id)->update([
            'clicks' => DB::raw('clicks + 1'),
            'total_cost' => DB::raw('COALESCE(total_cost, 0) + '.$cost),
        ]);

        $widgetReport = $this->widgetReport($widget, $publisherId, $date);
        DailyWidgetReport::whereKey($widgetReport->id)->update([
            'clicks' => DB::raw('clicks + 1'),
            'total_revenue' => DB::raw('COALESCE(total_revenue, 0) + '.$cost),
        ]);

        return [ClickOutcome::Billed, $campaign, $advertiserId];
    }

    public const MICROS_PER_CENT = 10_000;

    /**
     * Bill one completed rewarded view. Must run inside the caller's
     * transaction (the impression row is already locked and marked complete).
     *
     * @return array{cost_micros: int, publisher_micros: int, shortfall: bool}
     */
    public function billRewardedCompletion(RewardedImpression $impression): array
    {
        $none = ['cost_micros' => 0, 'publisher_micros' => 0, 'shortfall' => false];
        // Paid ads off: no money moves (a view of an ad issued before the switch still rewards the player).
        if (! config('adnetwork.paid_ads')) {
            return $none;
        }

        /** @var Campaign|null $campaign */
        $campaign = Campaign::whereKey($impression->campaign_id)->lockForUpdate()->first();
        $cost = $campaign?->costPerCompletionMicros() ?? 0;
        if ($cost <= 0) {
            return $none;
        }

        $advertiserId = $campaign->user_id;
        $publisherId = $impression->publisher_user_id;
        $users = User::whereIn('id', array_unique([$advertiserId, $publisherId]))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $advertiser = $users->get($advertiserId);
        $publisher = $users->get($publisherId);
        if (! $advertiser || ! $publisher) {
            return $none;
        }

        $debt = (int) $advertiser->advertiser_micros_pending + $cost;
        $debitCents = intdiv($debt, self::MICROS_PER_CENT);
        if ((int) $advertiser->advertiser_balance < $debitCents) {
            // The player watched; they keep the reward. The campaign pauses (see caller).
            return ['shortfall' => true] + $none;
        }

        $publisherMicros = (int) floor($cost * $this->publisherShare());
        $credit = (int) $publisher->publisher_micros_pending + $publisherMicros;
        $creditCents = intdiv($credit, self::MICROS_PER_CENT);

        User::whereKey($advertiserId)->update([
            'advertiser_balance' => DB::raw('advertiser_balance - '.$debitCents),
            'advertiser_micros_pending' => $debt % self::MICROS_PER_CENT,
        ]);
        User::whereKey($publisherId)->update([
            'publisher_balance' => DB::raw('publisher_balance + '.$creditCents),
            'publisher_micros_pending' => $credit % self::MICROS_PER_CENT,
        ]);

        return ['cost_micros' => $cost, 'publisher_micros' => $publisherMicros, 'shortfall' => false];
    }

    /**
     * After a rewarded completion: pause/resume campaigns for the new balance
     * and today's spend.
     */
    public function afterRewardedCompletion(string $campaignId, bool $shortfall): void
    {
        $campaign = Campaign::find($campaignId);
        if (! $campaign) {
            return;
        }
        $advertiser = User::find($campaign->user_id);
        if ($shortfall || ($advertiser && $advertiser->advertiser_balance < $this->campaignStatus->lowBalanceThreshold())) {
            $this->campaignStatus->refreshForAdvertiser($campaign->user_id);
        } elseif ($campaign->budget_amount > 0) {
            $this->campaignStatus->refresh($campaign, $advertiser);
        }
    }

    /**
     * Credit a paid deposit to the advertiser exactly once.
     *
     * @return bool true when the balance was credited by this call
     */
    public function creditDeposit(Deposit $deposit, ?string $paymentIntent = null): bool
    {
        $credited = DB::transaction(function () use ($deposit, $paymentIntent) {
            /** @var Deposit $locked */
            $locked = Deposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Deposit::STATUS_PAID) {
                return false;
            }

            $locked->forceFill([
                'status' => Deposit::STATUS_PAID,
                'paid_at' => now(),
                'stripe_payment_intent' => $paymentIntent ?? $locked->stripe_payment_intent,
            ])->save();

            User::whereKey($locked->user_id)->lockForUpdate()->first();
            User::whereKey($locked->user_id)->increment('advertiser_balance', $locked->amount_cents);

            return true;
        });

        if ($credited) {
            $this->campaignStatus->refreshForAdvertiser($deposit->user_id);
        }

        return $credited;
    }

    private function widgetReport(Widget $widget, string $publisherId, string $date): DailyWidgetReport
    {
        return DailyWidgetReport::firstOrCreate(
            ['widget_id' => $widget->id, 'report_date' => $date],
            [
                'site_id' => $widget->site_id,
                'publisher_user_id' => $publisherId,
                'impressions' => 0,
                'clicks' => 0,
                'total_revenue' => 0,
            ],
        );
    }
}
