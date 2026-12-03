<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Single-use authorization code of the Connect flow (10 minutes, PKCE S256).
 *
 * @property string $user_id
 * @property string $client_name
 * @property string $redirect_uri
 * @property string $code_challenge
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
class ConnectCode extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
