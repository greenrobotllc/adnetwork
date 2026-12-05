<?php

namespace App\Models;

use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An advertiser's campaign. Holds the bid (cost per click, cents), daily
 * budget (cents) and targeting. Owned by the advertiser (user_id).
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property int $bid_amount
 * @property int $budget_amount
 * @property bool $enabled
 * @property string $status
 * @property bool $whitelist_only
 * @property string $countries comma separated lower-case ISO codes or "all"
 */
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory, HasUuids;

    public const FORMAT_BANNER = 'banner';

    public const FORMAT_REWARDED = 'rewarded';

    /** Paid in money from the advertiser balance. */
    public const FUNDING_CASH = 'cash';

    /** Exchange campaign: paid in exchange credits; free on the advertiser's own apps. Rewarded only. */
    public const FUNDING_CREDITS = 'credits';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    public const STATUS_LOW_FUNDS = 'account_low_funds';

    public const STATUS_REACHED_BUDGET = 'campaign_reached_budget';

    public const STATUS_NO_ADS = 'no_ads';

    public const STATUS_ADS_PENDING_REVIEW = 'ads_pending_review';

    /**
     * Targeting fields that are copied onto each Ad row (legacy
     * denormalisation kept for backwards compatibility).
     */
    public const AD_SYNC_FIELDS = [
        'all_countries', 'countries', 'all_devices', 'desktop_enabled', 'mobile_enabled',
        'tablet_enabled', 'all_operating_systems', 'android_enabled', 'ios_enabled',
        'macos_enabled', 'windows_enabled', 'bid_amount', 'whitelist_only', 'format',
    ];

    /**
     * user_id, status, enabled and whitelist_only are system managed.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name', 'bid_amount', 'budget_amount', 'start_date', 'end_date',
        'all_countries', 'countries', 'all_devices', 'desktop_enabled', 'mobile_enabled',
        'tablet_enabled', 'all_operating_systems', 'android_enabled', 'ios_enabled',
        'macos_enabled', 'windows_enabled', 'bid_range_low', 'bid_range_high', 'format', 'bid_cpm_micros', 'funding',
    ];

    protected $attributes = [
        'status' => self::STATUS_NO_ADS,
        'enabled' => true,
        'whitelist_only' => false,
        'cost' => 0,
        'format' => self::FORMAT_BANNER,
        'bid_cpm_micros' => 0,
        'funding' => self::FUNDING_CASH,
    ];

    protected function casts(): array
    {
        return [
            'bid_amount' => 'integer',
            'bid_cpm_micros' => 'integer',
            'budget_amount' => 'integer',
            'bid_range_low' => 'integer',
            'bid_range_high' => 'integer',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'enabled' => 'boolean',
            'whitelist_only' => 'boolean',
            'all_countries' => 'boolean',
            'all_devices' => 'boolean',
            'desktop_enabled' => 'boolean',
            'mobile_enabled' => 'boolean',
            'tablet_enabled' => 'boolean',
            'all_operating_systems' => 'boolean',
            'android_enabled' => 'boolean',
            'ios_enabled' => 'boolean',
            'macos_enabled' => 'boolean',
            'windows_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class);
    }

    public function campaignBlocks(): HasMany
    {
        return $this->hasMany(CampaignBlock::class);
    }

    public function targetOnlies(): HasMany
    {
        return $this->hasMany(TargetOnly::class);
    }

    /**
     * @return list<string>
     */
    public function countryList(): array
    {
        if ($this->all_countries || $this->countries === null || $this->countries === 'all') {
            return [];
        }

        return array_values(array_filter(explode(',', $this->countries)));
    }

    public function isRewarded(): bool
    {
        return $this->format === self::FORMAT_REWARDED;
    }

    public function usesCredits(): bool
    {
        return $this->funding === self::FUNDING_CREDITS;
    }

    /** Cost of one completed rewarded view, in micros. */
    public function costPerCompletionMicros(): int
    {
        return intdiv((int) $this->bid_cpm_micros, 1000);
    }
}
