<?php

namespace App\Models;

use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A publisher's web site or mobile app. Owned by the publisher (user_id).
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $url
 * @property string $platform web|ios|android
 * @property string $approval_status approved|denied|pending
 */
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory, HasUuids;

    public const PLATFORMS = ['web' => 'Web', 'ios' => 'iOS', 'android' => 'Android', 'macos' => 'macOS', 'windows' => 'Windows'];

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DENIED = 'denied';

    public const STATUS_PENDING = 'pending';

    /** Ad exchange participation of the app's rewarded units. */
    public const EXCHANGE_OFF = 'off';

    public const EXCHANGE_BACKFILL = 'backfill';

    public const EXCHANGE_ALWAYS = 'always';

    public const EXCHANGE_MODES = [
        self::EXCHANGE_BACKFILL => 'Backfill: show exchange ads only when no paid ad is available (recommended)',
        self::EXCHANGE_ALWAYS => 'Always: exchange ads compete with paid ads',
        self::EXCHANGE_OFF => 'Off: paid ads only',
    ];

    protected $table = 'sites';

    /**
     * user_id and approval_status are set explicitly, never mass assigned.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'url', 'platform', 'exchange_mode'];

    protected $attributes = [
        'approval_status' => self::STATUS_PENDING,
        'exchange_mode' => self::EXCHANGE_BACKFILL,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function widgets(): HasMany
    {
        return $this->hasMany(Widget::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::STATUS_APPROVED;
    }
}
