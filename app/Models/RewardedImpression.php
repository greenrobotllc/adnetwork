<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One rewarded ad issued to one device (PROTOCOL.md §1–4).
 *
 * @property string $public_id
 * @property string $widget_id
 * @property string $ad_id
 * @property string $campaign_id
 * @property string $publisher_user_id
 * @property string $advertiser_user_id
 * @property string $device_id
 * @property int $min_view_seconds
 * @property Carbon $expires_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $clicked_at
 * @property int $cost_micros
 * @property int $publisher_micros
 * @property string $funding cash | credits | self (see FUNDING_*)
 * @property int $credit_micros exchange credits spent by the advertiser
 * @property int $publisher_credit_micros exchange credits earned by the publisher
 */
class RewardedImpression extends Model
{
    use MassPrunable;

    public const FUNDING_CASH = 'cash';

    /** Another member's exchange ad: paid in credits. */
    public const FUNDING_CREDITS = 'credits';

    /** The advertiser's exchange ad on their own app: free, nothing moves. */
    public const FUNDING_SELF = 'self';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'clicked_at' => 'datetime',
            'via_mediation' => 'boolean',
            'min_view_seconds' => 'integer',
            'cost_micros' => 'integer',
            'publisher_micros' => 'integer',
            'credit_micros' => 'integer',
            'publisher_credit_micros' => 'integer',
        ];
    }

    /** Earns no money: an exchange or self-promotion view. */
    public function isExchange(): bool
    {
        return $this->funding !== self::FUNDING_CASH;
    }

    /** @return BelongsTo<Widget, $this> */
    public function widget(): BelongsTo
    {
        return $this->belongsTo(Widget::class);
    }

    /** @return BelongsTo<Ad, $this> */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /** Raw impressions are kept 90 days; daily reports keep the totals. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }

    public static function findByToken(string $token): ?self
    {
        if (! preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }

        return static::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
