<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daily per widget counters for publishers. total_revenue is GROSS spend
 * (cents); apply AdAccounting::publisherShareOf() for the publisher's cut.
 */
class DailyWidgetReport extends Model
{
    protected $fillable = [
        'report_date', 'widget_id', 'publisher_user_id', 'site_id', 'impressions', 'clicks',
        'total_revenue', 'avg_cpc', 'rpm',
    ];
}
