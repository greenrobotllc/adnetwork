<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One billed click. cost is the gross amount debited from the advertiser,
 * publisher_revenue what was credited to the publisher (both cents).
 * impression_id is unique, so an impression can be billed at most once.
 *
 * Note: rows written before the 2026 rewrite have advertiser_user_id and
 * publisher_user_id swapped and a null impression_id/publisher_revenue.
 */
class Click extends Model
{
    protected $fillable = [
        'widget_id', 'ad_id', 'campaign_id', 'cost', 'publisher_revenue', 'ip_address',
        'click_date', 'advertiser_user_id', 'publisher_user_id', 'impression_id',
    ];

    protected function casts(): array
    {
        return [
            'cost' => 'integer',
            'publisher_revenue' => 'integer',
        ];
    }
}
