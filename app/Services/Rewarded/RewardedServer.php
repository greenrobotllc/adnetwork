<?php

namespace App\Services\Rewarded;

use App\Jobs\SendRewardCallback;
use App\Models\Ad;
use App\Models\RewardedImpression;
use App\Models\Widget;
use App\Services\AdAccounting;
use App\Services\AdSelector;
use App\Services\ExchangeCredits;
use App\Services\GeoLocator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Issues rewarded ads and handles their start / complete / click calls.
 */
class RewardedServer
{
    public const TTL_MINUTES = 60;

    public function __construct(
        private readonly AdSelector $selector,
        private readonly GeoLocator $geo,
        private readonly AdAccounting $accounting,
        private readonly RewardedReports $reports,
        private readonly ExchangeCredits $credits,
    ) {}

    /** Rewarded unit by public key, only on an approved site. */
    public function unit(string $key): ?Widget
    {
        $widget = Widget::with('site')->where('public_key', $key)->where('format', Widget::FORMAT_REWARDED)->first();

        return $widget && $widget->site?->isApproved() ? $widget : null;
    }

    /** @return array<string, mixed>|null the protocol's "ad" object, null = no fill */
    public function fill(Widget $widget, RewardedRequest $req): ?array
    {
        $country = $this->geo->countryForIp($req->ip);
        $ad = $this->selector->select($widget, $req->device(), $country, exchange: $req->exchange);
        if ($ad === null || ! $ad->mediaSrc()) {
            $this->reports->bump($widget, null, ['requests' => 1]);

            return null;
        }
        $ad->loadMissing('campaign');
        $funding = match (true) {
            ! $ad->campaign->usesCredits() => RewardedImpression::FUNDING_CASH,
            $ad->campaign->user_id === $widget->site->user_id => RewardedImpression::FUNDING_SELF,
            default => RewardedImpression::FUNDING_CREDITS,
        };
        $exchange = $funding !== RewardedImpression::FUNDING_CASH;

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $duration = max(1, (int) $ad->duration_seconds);
        $minView = min($duration, max(0, (int) ($ad->min_view_seconds ?? min(15, $duration))));

        $impression = RewardedImpression::query()->create([
            'public_id' => 'imp_'.Str::lower((string) Str::ulid()),
            'token_hash' => hash('sha256', $token),
            'widget_id' => $widget->id,
            'site_id' => $widget->site_id,
            'ad_id' => $ad->id,
            'campaign_id' => $ad->campaign_id,
            'publisher_user_id' => $widget->site->user_id,
            'advertiser_user_id' => $ad->campaign->user_id,
            'device_id' => $req->deviceId,
            'platform' => $req->platform,
            'ip_address' => $req->ip,
            'country' => $country,
            'user_id' => $req->userId,
            'custom_data' => $req->customData,
            'via_mediation' => $req->viaMediation,
            'min_view_seconds' => $minView,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'funding' => $funding,
        ]);
        $this->reports->bump($widget, $ad, ['requests' => 1, 'fills' => 1, 'exchange_fills' => $exchange ? 1 : 0]);

        $url = fn (string $action) => route('rewarded.'.$action, ['token' => $token]);

        return [
            'id' => $impression->public_id,
            'format' => $ad->media_kind === 'image' ? 'image' : 'video',
            'media_url' => $ad->mediaSrc(),
            'media_type' => $ad->media_type,
            'width' => null,
            'height' => null,
            'duration_seconds' => $duration,
            'min_view_seconds' => $minView,
            'headline' => $ad->headline,
            'body' => $ad->body,
            'cta' => $ad->cta ?: 'Learn more',
            'icon_url' => $ad->imageSrc(),
            'advertiser' => $ad->brand_name,
            'click_url' => $url('click'),
            'start_url' => $url('start'),
            'complete_url' => $url('complete'),
            'reward' => ['type' => $widget->reward_type ?: 'coins', 'amount' => (int) ($widget->reward_amount ?: 1)],
            'expires_at' => $impression->expires_at->utc()->toIso8601ZuluString(),
            // Exchange or self-promotion: rewards the player as usual but earns no money.
            'exchange' => $exchange,
        ];
    }

    public function start(RewardedImpression $imp, string $deviceId): bool
    {
        if (! hash_equals($imp->device_id, strtolower($deviceId)) || $imp->expires_at->isPast()) {
            return false;
        }
        $updated = RewardedImpression::query()->whereKey($imp->id)->whereNull('started_at')
            ->update(['started_at' => now(), 'updated_at' => now()]);
        if ($updated === 1) {
            $this->reports->bump($imp->widget, $imp->ad, ['starts' => 1]);
        }

        return true;
    }

    /**
     * @return array{rewarded: bool, reason?: string, reward?: array, transaction_id?: string, receipt?: string}
     */
    public function complete(RewardedImpression $imp, string $deviceId): array
    {
        $refuse = fn (string $reason) => ['rewarded' => false, 'reason' => $reason];
        $widget = $imp->widget;

        if (! hash_equals($imp->device_id, strtolower($deviceId))) {
            return $refuse('device_mismatch');
        }
        if ($imp->completed_at !== null) {
            return $refuse('already_completed');
        }
        if ($imp->expires_at->isPast()) {
            return $refuse('expired');
        }
        if ($imp->started_at === null) {
            return $refuse('not_started');
        }
        if ($imp->started_at->diffInMilliseconds(now()) < ($imp->min_view_seconds - 1) * 1000) {
            return $refuse('too_soon');
        }

        $txn = 'txn_'.Str::lower((string) Str::ulid());
        $result = DB::transaction(function () use ($imp, $widget, $txn) {
            $locked = RewardedImpression::query()->whereKey($imp->id)->lockForUpdate()->first();
            if ($locked->completed_at !== null) {
                return 'already_completed';
            }
            $today = RewardedImpression::query()
                ->where('widget_id', $widget->id)
                ->where('device_id', $locked->device_id)
                ->where('completed_at', '>=', now()->startOfDay())
                ->count();
            if ($today >= $widget->rewards_per_device_per_day) {
                return 'daily_cap';
            }

            $locked->forceFill(['completed_at' => now(), 'transaction_id' => $txn])->save();
            if ($locked->isExchange()) {
                $settled = $this->credits->settleCompletion($locked);
                $locked->forceFill(['credit_micros' => $settled['credit_micros'], 'publisher_credit_micros' => $settled['publisher_credit_micros']])->save();

                return $settled + ['cost_micros' => 0, 'publisher_micros' => 0, 'exchange' => true];
            }
            $bill = $this->accounting->billRewardedCompletion($locked);
            $locked->forceFill(['cost_micros' => $bill['cost_micros'], 'publisher_micros' => $bill['publisher_micros']])->save();

            return $bill + ['credit_micros' => 0, 'publisher_credit_micros' => 0, 'exchange' => false];
        });
        if (! is_array($result)) {
            return $refuse($result);
        }

        if ($result['exchange']) {
            if ($result['shortfall']) {
                Log::info('Exchange view not settled: advertiser is out of credits', ['campaign' => $imp->campaign_id, 'impression' => $imp->public_id]);
            }
        } else {
            if ($result['shortfall']) {
                Log::warning('Rewarded completion not billed: advertiser balance too low', ['campaign' => $imp->campaign_id, 'impression' => $imp->public_id]);
            }
            $this->accounting->afterRewardedCompletion($imp->campaign_id, $result['shortfall']);
        }
        $this->reports->bump($widget, $imp->ad, [
            'completions' => 1,
            'cost_micros' => $result['cost_micros'],
            'publisher_micros' => $result['publisher_micros'],
            'credits_spent_micros' => $result['credit_micros'],
            'credits_earned_micros' => $result['publisher_credit_micros'],
        ]);

        $rewardType = $widget->reward_type ?: 'coins';
        $rewardAmount = (int) ($widget->reward_amount ?: 1);
        $payload = [
            'txn' => $txn,
            'unit' => $widget->public_key,
            'reward_type' => $rewardType,
            'reward_amount' => $rewardAmount,
            'user_id' => $imp->user_id,
            'custom_data' => $imp->custom_data,
            'ts' => now()->getTimestamp(),
        ];
        if ($widget->callback_url) {
            SendRewardCallback::dispatch($widget->public_key, RewardSigner::callbackUrl($widget->callback_url, [
                'ad_network' => 'liberty',
                'ad_unit' => $widget->public_key,
                'reward_type' => $rewardType,
                'reward_amount' => $rewardAmount,
                'timestamp' => $payload['ts'],
                'transaction_id' => $txn,
                'user_id' => $imp->user_id,
                'custom_data' => $imp->custom_data,
            ], $widget->secret));
        }

        return [
            'rewarded' => true,
            'reward' => ['type' => $rewardType, 'amount' => $rewardAmount],
            'transaction_id' => $txn,
            'receipt' => RewardSigner::receipt($payload, (string) $widget->secret),
        ];
    }

    /**
     * Counts the click once (only after start); returns the ad's stored
     * landing URL for the impression's platform (its store link if set).
     */
    public function click(RewardedImpression $imp): ?string
    {
        if ($imp->started_at !== null) {
            $updated = RewardedImpression::query()->whereKey($imp->id)->whereNull('clicked_at')
                ->update(['clicked_at' => now(), 'updated_at' => now()]);
            if ($updated === 1) {
                $this->reports->bump($imp->widget, $imp->ad, ['clicks' => 1]);
            }
        }

        return $imp->ad?->destinationUrl($imp->platform);
    }
}
