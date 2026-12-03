<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Advertiser-side whitelist entry, used when campaign->whitelist_only is set.
 */
class TargetOnly extends Model
{
    protected $table = 'target_onlies';

    protected $fillable = ['site_id', 'campaign_id'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
