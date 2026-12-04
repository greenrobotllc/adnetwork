<?php

namespace App\Services\Rewarded;

use App\Models\Ad;
use App\Models\Widget;
use Illuminate\Support\Facades\DB;

/**
 * Daily rewarded counters per ad unit and ad ('' = request with no fill).
 */
class RewardedReports
{
    public const FIELDS = [
        'requests', 'fills', 'starts', 'completions', 'clicks', 'cost_micros', 'publisher_micros',
        'exchange_fills', 'credits_spent_micros', 'credits_earned_micros',
    ];

    /** @param array<string, int> $by field => amount */
    public function bump(Widget $widget, ?Ad $ad, array $by): void
    {
        $by = array_intersect_key($by, array_flip(self::FIELDS));
        $now = now();

        DB::table('rewarded_daily_reports')->upsert(
            [[
                'report_date' => $now->copy()->utc()->toDateString(),
                'widget_id' => $widget->id,
                'ad_id' => $ad->id ?? '',
                'campaign_id' => $ad?->campaign_id,
                'publisher_user_id' => $widget->user_id,
                'advertiser_user_id' => $ad?->campaign?->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $by],
            ['report_date', 'widget_id', 'ad_id'],
            array_map(fn (string $f) => DB::raw($f.' + '.(int) $by[$f]), array_combine(array_keys($by), array_keys($by)))
                + ['updated_at' => $now],
        );
    }
}
