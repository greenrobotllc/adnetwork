<?php

namespace App\Models;

use Database\Factories\WidgetFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An ad unit / placement on a publisher site ("widget id" in embed codes).
 *
 * @property string $id
 * @property string $user_id publisher (always equal to the site owner)
 * @property string $site_id
 * @property string $name
 * @property string $status
 */
class Widget extends Model
{
    /** @use HasFactory<WidgetFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    public const FORMAT_BANNER = 'banner';

    public const FORMAT_REWARDED = 'rewarded';

    protected $fillable = ['name', 'reward_type', 'reward_amount', 'rewards_per_device_per_day', 'callback_url'];

    protected $hidden = ['secret'];

    protected $attributes = [
        'status' => 'approved',
        'format' => self::FORMAT_BANNER,
        'rewards_per_device_per_day' => 20,
    ];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'reward_amount' => 'integer',
            'rewards_per_device_per_day' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $widget) {
            if ($widget->format === self::FORMAT_REWARDED) {
                $widget->public_key ??= 'ru_'.Str::lower(Str::random(20));
                $widget->secret ??= Str::random(48);
            }
        });
    }

    public function isRewarded(): bool
    {
        return $this->format === self::FORMAT_REWARDED;
    }

    public function rotateSecret(): string
    {
        $this->secret = Str::random(48);
        $this->save();

        return $this->secret;
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
