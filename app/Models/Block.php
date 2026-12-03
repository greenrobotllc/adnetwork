<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Publisher-side block: the site owner refuses ads from a campaign.
 */
class Block extends Model
{
    protected $fillable = ['site_id', 'campaign_id'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
