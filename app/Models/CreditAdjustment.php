<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Exchange credits created or removed outside a rewarded view: admin grants
 * and revocations, and the one-time starter credits. Views are recorded on
 * rewarded_impressions (credit_micros / publisher_credit_micros).
 *
 * @property string $user_id
 * @property string|null $admin_user_id
 * @property int $amount_micros signed
 * @property string $reason grant | revoke | starter
 * @property string|null $note
 */
class CreditAdjustment extends Model
{
    public const REASON_GRANT = 'grant';

    public const REASON_REVOKE = 'revoke';

    public const REASON_STARTER = 'starter';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_micros' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }
}
