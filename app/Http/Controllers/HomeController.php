<?php

namespace App\Http\Controllers;

use App\Models\Click;
use App\Models\DailyAdUnitReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard with today's advertiser and publisher numbers.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = now()->toDateString();

        $spentToday = (int) Click::where('advertiser_user_id', $user->id)->where('click_date', $today)->sum('cost');
        $earnedToday = (int) Click::where('publisher_user_id', $user->id)->where('click_date', $today)->sum('publisher_revenue');

        $todayReports = DailyAdUnitReport::where('advertiser_user_id', $user->id)->where('report_date', $today);
        $clicksToday = (int) (clone $todayReports)->sum('clicks');
        $impressionsToday = (int) (clone $todayReports)->sum('impressions');
        $ctrToday = $impressionsToday > 0 ? ($clicksToday / $impressionsToday) * 100 : 0.0;

        return view('home', compact('user', 'spentToday', 'earnedToday', 'clicksToday', 'impressionsToday', 'ctrToday'));
    }
}
