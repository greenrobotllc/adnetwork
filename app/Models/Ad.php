<?php

namespace App\Models;

use Database\Factories\AdFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A creative belonging to a campaign. Targeting columns are copies of the
 * campaign's (see Campaign::AD_SYNC_FIELDS); the campaign is the source of
 * truth for ad selection.
 *
 * @property string $id
 * @property string $user_id advertiser
 * @property string $campaign_id
 * @property string $url click destination (http/https only)
 * @property string|null $url_ios optional App Store link for iPhone, iPad and Vision Pro clicks
 * @property string|null $url_android optional Google Play link
 * @property string|null $url_macos optional Mac App Store link (also Mac Catalyst)
 * @property string|null $url_windows optional Microsoft Store link
 * @property string $headline
 * @property string $brand_name
 * @property string $image_url path on the default filesystem disk
 * @property string $status approved|denied|pending
 * @property bool $enabled
 */
class Ad extends Model
{
    /** @use HasFactory<AdFactory> */
    use HasFactory, HasUuids;

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DENIED = 'denied';

    public const STATUS_PENDING = 'pending';

    protected $table = 'ads';

    /**
     * Rewarded request platform => the column holding that platform's own
     * click destination. Platforms not listed (web) use the main url.
     */
    public const PLATFORM_URL_COLUMNS = [
        'ios' => 'url_ios',
        'ipados' => 'url_ios',
        'visionos' => 'url_ios',
        'android' => 'url_android',
        'macos' => 'url_macos',
        'catalyst' => 'url_macos',
        'windows' => 'url_windows',
    ];

    /**
     * Only creative content is mass assignable; status, ownership and the
     * campaign copies are set explicitly.
     *
     * @var list<string>
     */
    protected $fillable = ['url', 'headline', 'brand_name'];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'enabled' => true,
        'weight' => 0.01,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'campaign_enabled' => 'boolean',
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
            'bid_amount' => 'integer',
            'duration_seconds' => 'integer',
            'min_view_seconds' => 'integer',
            'weight' => 'float',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Public URL of the creative image on the configured default disk.
     */
    public function imageSrc(): ?string
    {
        if (! $this->image_url) {
            return null;
        }

        return Storage::disk(config('filesystems.default'))->url($this->image_url);
    }

    /**
     * The click destination, only if it is an http(s) URL. With a platform,
     * that platform's own link wins when one is set (for example the
     * Microsoft Store page for Windows players). Legacy rows stored without a
     * scheme get "http://". Returns null for anything else (javascript:,
     * data:, ...), so it is safe to use in href / redirects.
     */
    public function destinationUrl(?string $platform = null): ?string
    {
        $column = self::PLATFORM_URL_COLUMNS[$platform] ?? null;
        $platformUrl = $column ? self::safeUrl($this->getAttribute($column), legacy: false) : null;

        return $platformUrl ?? self::safeUrl($this->url, legacy: true);
    }

    /**
     * @param  bool  $legacy  give scheme-less values "http://" (only old main
     *                        URLs need this; platform links must name their scheme)
     */
    private static function safeUrl(?string $url, bool $legacy): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            if (! $legacy) {
                return null;
            }
            $url = 'http://'.ltrim($url, '/');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);

        return in_array($scheme, ['http', 'https'], true) && is_string($host) && $host !== '' ? $url : null;
    }

    /**
     * Copy targeting/bid/status fields from the owning campaign.
     */
    public function fillFromCampaign(Campaign $campaign): static
    {
        foreach (Campaign::AD_SYNC_FIELDS as $field) {
            $this->setAttribute($field, $campaign->getAttribute($field));
        }

        $this->campaign_status = $campaign->status;
        $this->campaign_enabled = $campaign->enabled;

        return $this;
    }

    public function isRewarded(): bool
    {
        return $this->format === Campaign::FORMAT_REWARDED;
    }

    /** Public URL of the rewarded creative (video or image). */
    public function mediaSrc(): ?string
    {
        return $this->media_path ? Storage::disk(config('filesystems.default'))->url($this->media_path) : null;
    }
}
