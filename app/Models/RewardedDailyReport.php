<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daily rewarded counters per ad unit and ad (ad_id '' = no fill).
 */
class RewardedDailyReport extends Model
{
    protected $guarded = ['id'];

    /** Totals for one unit over the last $days days (UTC). */
    public static function forWidget(string $widgetId, int $days = 7): object
    {
        $row = static::query()
            ->where('widget_id', $widgetId)
            ->where('report_date', '>=', now('UTC')->subDays($days - 1)->toDateString())
            ->selectRaw('COALESCE(SUM(requests),0) requests, COALESCE(SUM(fills),0) fills, COALESCE(SUM(starts),0) starts, COALESCE(SUM(completions),0) completions, COALESCE(SUM(clicks),0) clicks, COALESCE(SUM(publisher_micros),0) earnings_micros')
            ->first();

        return (object) array_map('intval', $row?->getAttributes() ?? []);
    }
}
