<?php

namespace App\Console\Commands;

use App\Models\Ad;
use App\Models\Click;
use App\Models\DailyAdUnitReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Port of the old public GET /refresh endpoint: updates today's average CPC
 * and RPM per ad, each ad's average RPM, and the selection weight used by
 * AdSelector (weight = rpm + bid / total_rpm, minimum 0.1).
 */
#[Signature('adnetwork:recalculate-weights')]
#[Description('Recalculate ad RPMs and AdSelector weights')]
class RecalculateAdWeights extends Command
{
    public function handle(): int
    {
        $today = now()->toDateString();

        $clicks = Click::where('click_date', $today)
            ->groupBy('ad_id')
            ->selectRaw('ad_id, AVG(cost) as avg_cpc, SUM(cost) as total_cost')
            ->get();

        foreach ($clicks as $click) {
            $reports = DailyAdUnitReport::where('ad_unit_id', $click->ad_id)->where('report_date', $today);
            $impressions = (int) (clone $reports)->sum('impressions');

            (clone $reports)->update([
                'avg_cpc' => (int) round((float) $click->avg_cpc),
                'rpm' => $impressions > 0 ? (int) round(($click->total_cost / $impressions) * 1000) : null,
            ]);
        }

        $averages = DailyAdUnitReport::whereNotNull('rpm')
            ->groupBy('ad_unit_id')
            ->selectRaw('ad_unit_id, AVG(rpm) as avg_rpm')
            ->pluck('avg_rpm', 'ad_unit_id');

        foreach ($averages as $adId => $avgRpm) {
            Ad::whereKey($adId)->update(['rpm' => (int) round((float) $avgRpm)]);
        }

        $totalRpm = (float) Ad::sum('rpm') ?: 0.1;
        $averageRpm = (float) Ad::whereNotNull('rpm')->avg('rpm');

        $rows = DB::table('ads')
            ->join('campaigns', 'campaigns.id', '=', 'ads.campaign_id')
            ->select('ads.id', 'ads.rpm', 'campaigns.bid_amount')
            ->get();

        foreach ($rows as $row) {
            // New / low-traffic ads borrow the network average RPM.
            $rpm = ($row->rpm === null || $row->rpm < 10) ? $averageRpm : (float) $row->rpm;
            $weight = max(0.1, $rpm + ((float) $row->bid_amount / $totalRpm));

            Ad::whereKey($row->id)->update(['weight' => $weight]);
        }

        $this->info('Recalculated weights for '.count($rows).' ads.');

        return self::SUCCESS;
    }
}
