<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Widget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Adserver integration (PROTOCOL.md §8): the publisher's units and their
 * rewarded numbers, authenticated with the publisher API key.
 */
class PublisherUnitsController extends Controller
{
    /** exchange_fills earn no money (exchange or self-promotion); leave them out of eCPM. */
    public const REPORT_FIELDS = [
        'requests', 'fills', 'starts', 'completions', 'clicks', 'revenue_micros', 'exchange_fills', 'credits_earned_micros',
    ];

    /** GET /api/v1/publisher/units */
    public function units(Request $request): JsonResponse
    {
        $units = Widget::query()->with('site')
            ->whereHas('site', fn ($q) => $q->where('user_id', $request->user()->id))
            ->orderBy('name')->get()
            ->map(fn (Widget $w) => array_filter([
                'key' => $w->isRewarded() ? $w->public_key : $w->id,
                'name' => $w->name,
                'format' => $w->format ?: Widget::FORMAT_BANNER,
                'site' => $w->site?->name,
                'platform' => $w->site?->platform,
                'approved' => (bool) $w->site?->isApproved(),
                'reward_type' => $w->isRewarded() ? $w->reward_type : null,
                'reward_amount' => $w->isRewarded() ? $w->reward_amount : null,
            ], fn ($v) => $v !== null))
            ->values();

        return response()->json(['units' => $units]);
    }

    /** GET /api/v1/publisher/report?date=YYYY-MM-DD (UTC) */
    public function report(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        $rows = DB::table('rewarded_daily_reports')
            ->join('widgets', 'widgets.id', '=', 'rewarded_daily_reports.widget_id')
            ->where('rewarded_daily_reports.publisher_user_id', $request->user()->id)
            ->where('report_date', $date)
            ->groupBy('widgets.public_key')
            ->selectRaw('widgets.public_key AS `key`, SUM(requests) requests, SUM(fills) fills, SUM(starts) starts, SUM(completions) completions, SUM(clicks) clicks, SUM(publisher_micros) revenue_micros, SUM(exchange_fills) exchange_fills, SUM(credits_earned_micros) credits_earned_micros')
            ->get()
            ->map(fn ($r) => ['key' => $r->key] + array_map('intval', array_intersect_key((array) $r, array_flip(self::REPORT_FIELDS))));

        return response()->json(['date' => $date, 'units' => $rows->values()]);
    }
}
