<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A publisher API token for one connected app (e.g. an adserver).
 *
 * @property int $id
 * @property string $user_id
 * @property string $name
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 */
class ApiToken extends Model
{
    protected $fillable = ['name'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Creates a token and returns [model, plaintext]. Only the hash is stored.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name): array
    {
        $plain = 'lat_'.Str::random(48);
        $token = new self(['name' => mb_substr($name, 0, 120)]);
        $token->user_id = $user->id;
        $token->token_hash = User::hashApiKey($plain);
        $token->save();

        return [$token, $plain];
    }

    public static function findActive(string $plain): ?self
    {
        return self::query()->with('user')
            ->where('token_hash', User::hashApiKey($plain))
            ->whereNull('revoked_at')
            ->first();
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }
}
