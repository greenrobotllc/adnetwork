<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A network member. Every user can act both as an advertiser (owns
 * campaigns/ads, has an advertiser_balance that is debited per click) and as
 * a publisher (owns sites/widgets, has a publisher_balance that is credited
 * per click). Balances are integer cents.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property bool $is_admin
 * @property int $advertiser_balance
 * @property int $publisher_balance
 * @property string|null $api_key sha256 hash of the publisher API key
 * @property Carbon|null $email_verified_at
 * @property string|null $pending_email new address waiting for confirmation
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'api_key',
    ];

    protected $attributes = [
        'advertiser_balance' => 0,
        'publisher_balance' => 0,
        'is_admin' => false,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'is_admin' => 'boolean',
            'advertiser_balance' => 'integer',
            'publisher_balance' => 'integer',
            'advertiser_micros_pending' => 'integer',
            'publisher_micros_pending' => 'integer',
            'exchange_credit_micros' => 'integer',
            'exchange_starter_granted_at' => 'datetime',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function widgets(): HasMany
    {
        return $this->hasMany(Widget::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /** @param  string  $token */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    /**
     * Hash a plaintext publisher API key for storage / lookup.
     */
    public static function hashApiKey(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    /**
     * Generate (or rotate) this user's publisher API key. Only the sha256
     * hash is stored; the plaintext is returned once for display.
     */
    public function rotateApiKey(): string
    {
        $plain = 'lan_'.Str::random(40);

        $this->forceFill(['api_key' => self::hashApiKey($plain)])->save();

        return $plain;
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->api_key);
    }

    /**
     * Constant-time check of a plaintext key against the stored hash.
     */
    public function apiKeyMatches(string $plainKey): bool
    {
        return $this->hasApiKey() && hash_equals((string) $this->api_key, self::hashApiKey($plainKey));
    }
}
