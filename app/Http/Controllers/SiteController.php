<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteRequest;
use App\Models\Block;
use App\Models\DailyAdUnitReport;
use App\Models\RewardedDailyReport;
use App\Models\Site;
use App\Models\Widget;
use App\Services\AdAccounting;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function __construct(private readonly AdAccounting $accounting) {}

    public function index(Request $request): View
    {
        $range = DateRange::fromRequest($request);
        $sites = $request->user()->sites()->orderBy('created_at')->get();

        $stats = DailyAdUnitReport::query()
            ->whereIn('site_id', $sites->modelKeys())
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('site_id')
            ->selectRaw('site_id, SUM(impressions) as impressions, SUM(clicks) as clicks, SUM(total_cost) as total_cost')
            ->get()
            ->keyBy('site_id');

        $accounting = $this->accounting;

        return view('sites.index', compact('sites', 'stats', 'range', 'accounting'));
    }

    public function create(): View
    {
        return view('sites.create', ['site' => new Site(['platform' => 'web'])]);
    }

    public function store(SiteRequest $request): RedirectResponse
    {
        $site = new Site($request->validated());
        $site->user_id = $request->user()->id;
        $site->approval_status = Site::STATUS_PENDING;
        $site->save();

        return redirect()->route('sites.index')->with('status', 'Site added and awaiting approval.');
    }

    public function show(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        $range = DateRange::fromRequest($request, 'month');

        $reports = DailyAdUnitReport::query()
            ->where('site_id', $site->id)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('report_date')
            ->orderBy('report_date')
            ->selectRaw('report_date, SUM(impressions) as impressions, SUM(clicks) as clicks, SUM(total_cost) as total_cost')
            ->get();

        $accounting = $this->accounting;
        $hasRewarded = $site->widgets()->where('format', Widget::FORMAT_REWARDED)->exists();
        $rewarded = $hasRewarded ? RewardedDailyReport::query()
            ->join('widgets', 'widgets.id', '=', 'rewarded_daily_reports.widget_id')
            ->where('widgets.site_id', $site->id)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('report_date')->orderBy('report_date')
            ->selectRaw('report_date, SUM(requests) requests, SUM(fills) fills, SUM(completions) completions, SUM(rewarded_daily_reports.clicks) clicks, SUM(publisher_micros) earnings_micros')
            ->get() : null;

        return view('sites.show', compact('site', 'reports', 'range', 'accounting', 'rewarded'));
    }

    public function settings(Site $site): View
    {
        $this->authorize('update', $site);

        return view('sites.settings', compact('site'));
    }

    public function update(SiteRequest $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $site->fill($request->validated());

        // A different URL or platform must be reviewed again.
        if ($site->isDirty(['url', 'platform'])) {
            $site->approval_status = Site::STATUS_PENDING;
        }

        $site->save();

        return redirect()->route('sites.index')->with('status', 'Site saved.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        DB::transaction(function () use ($site) {
            Widget::where('site_id', $site->id)->delete();
            Block::where('site_id', $site->id)->delete();
            $site->delete();
        });

        return redirect()->route('sites.index')->with('status', 'Site deleted.');
    }

    public function content(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        $range = DateRange::fromRequest($request, 'month');
        $widgets = Widget::where('site_id', $site->id)->orderBy('created_at')->get();

        $stats = DailyAdUnitReport::query()
            ->whereIn('publisher_widget_id', $widgets->modelKeys())
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('publisher_widget_id')
            ->selectRaw('publisher_widget_id, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->get()
            ->keyBy('publisher_widget_id');

        $rewardedStats = RewardedDailyReport::query()
            ->whereIn('widget_id', $widgets->where('format', Widget::FORMAT_REWARDED)->modelKeys())
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('widget_id')
            ->selectRaw('widget_id, SUM(completions) completions, SUM(publisher_micros) earnings_micros')
            ->get()
            ->keyBy('widget_id');

        return view('sites.content', compact('site', 'widgets', 'stats', 'rewardedStats', 'range'));
    }

    public function targeting(Site $site): View
    {
        $this->authorize('view', $site);

        $blocks = Block::where('site_id', $site->id)->orderBy('id')->get();

        return view('sites.targeting', compact('site', 'blocks'));
    }
}
