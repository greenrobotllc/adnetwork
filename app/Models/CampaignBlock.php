<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Advertiser-side blacklist: the campaign owner refuses a site.
 */
class CampaignBlock extends Model
{
    protected $fillable = ['site_id', 'campaign_id'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
