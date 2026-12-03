<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daily per ad + widget counters. total_cost is gross advertiser spend
 * (cents); apply AdAccounting::publisherShareOf() for publisher revenue.
 */
class DailyAdUnitReport extends Model
{
    protected $fillable = [
        'ad_unit_id', 'report_date', 'impressions', 'clicks', 'total_cost', 'publisher_widget_id',
        'campaign_id', 'site_id', 'advertiser_user_id', 'publisher_user_id',
    ];
}
