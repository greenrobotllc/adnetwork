<?php

namespace App\Http\Controllers;

use App\Http\Requests\CampaignRequest;
use App\Models\Ad;
use App\Models\Campaign;
use App\Models\CampaignBlock;
use App\Models\Click;
use App\Models\DailyAdUnitReport;
use App\Models\RewardedDailyReport;
use App\Models\TargetOnly;
use App\Services\CampaignStatus;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public function __construct(private readonly CampaignStatus $statuses) {}

    public function index(Request $request): View
    {
        $range = DateRange::fromRequest($request);
        $campaigns = $request->user()->campaigns()->orderBy('created_at')->get();
        $ids = $campaigns->modelKeys();

        $stats = DailyAdUnitReport::query()
            ->whereIn('campaign_id', $ids)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->get()
            ->keyBy('campaign_id');

        $costs = Click::query()
            ->whereIn('campaign_id', $ids)
            ->whereBetween('click_date', $range->toArray())
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id, SUM(cost) as cost')
            ->pluck('cost', 'campaign_id');

        $rewarded = RewardedDailyReport::query()
            ->whereIn('campaign_id', $ids)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id, SUM(fills) fills, SUM(completions) completions, SUM(cost_micros) cost_micros, SUM(credits_spent_micros) credits_spent_micros')
            ->get()
            ->keyBy('campaign_id');

        return view('campaigns.index', compact('campaigns', 'stats', 'costs', 'rewarded', 'range'));
    }

    public function create(): View
    {
        $campaign = new Campaign([
            'bid_amount' => 1,
            'budget_amount' => 1000,
            'all_countries' => true,
            'countries' => 'all',
            'all_devices' => true,
            'all_operating_systems' => true,
        ]);

        return view('campaigns.create', compact('campaign'));
    }

    public function store(CampaignRequest $request): RedirectResponse
    {
        $campaign = new Campaign($request->campaignAttributes());
        $campaign->user_id = $request->user()->id;
        $campaign->status = Campaign::STATUS_NO_ADS;
        $campaign->enabled = true;
        $campaign->save();

        return redirect()->route('campaigns.content', $campaign)
            ->with('status', 'Campaign created. Add an ad to start delivering.');
    }

    public function show(Request $request, Campaign $campaign): View
    {
        $this->authorize('view', $campaign);

        $range = DateRange::fromRequest($request, 'month');

        $reports = DailyAdUnitReport::query()
            ->where('campaign_id', $campaign->id)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('report_date')
            ->orderBy('report_date')
            ->selectRaw('report_date, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->get();

        $costs = Click::query()
            ->where('campaign_id', $campaign->id)
            ->whereBetween('click_date', $range->toArray())
            ->groupBy('click_date')
            ->selectRaw('click_date, SUM(cost) as cost')
            ->pluck('cost', 'click_date');

        return view('campaigns.show', compact('campaign', 'reports', 'costs', 'range'));
    }

    public function settings(Campaign $campaign): View
    {
        $this->authorize('update', $campaign);

        return view('campaigns.settings', compact('campaign'));
    }

    public function update(CampaignRequest $request, Campaign $campaign): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $campaign->fill($request->campaignAttributes($campaign))->save();

        // Re-evaluates budget / funds and copies targeting + bid onto the ads.
        $this->statuses->refresh($campaign);

        return redirect()->route('campaigns.settings', $campaign)->with('status', 'Campaign saved.');
    }

    public function content(Request $request, Campaign $campaign): View
    {
        $this->authorize('view', $campaign);

        $range = DateRange::fromRequest($request, 'month');
        $ads = Ad::where('campaign_id', $campaign->id)->orderBy('created_at')->get();
        $ids = $ads->modelKeys();

        $stats = DailyAdUnitReport::query()
            ->whereIn('ad_unit_id', $ids)
            ->whereBetween('report_date', $range->toArray())
            ->groupBy('ad_unit_id')
            ->selectRaw('ad_unit_id, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->get()
            ->keyBy('ad_unit_id');

        $costs = Click::query()
            ->whereIn('ad_id', $ids)
            ->whereBetween('click_date', $range->toArray())
            ->groupBy('ad_id')
            ->selectRaw('ad_id, SUM(cost) as cost')
            ->pluck('cost', 'ad_id');

        return view('campaigns.content', compact('campaign', 'ads', 'stats', 'costs', 'range'));
    }

    public function targeting(Campaign $campaign): View
    {
        $this->authorize('view', $campaign);

        if ($campaign->whitelist_only) {
            $targetonly = TargetOnly::where('campaign_id', $campaign->id)->orderBy('id')->get();

            return view('campaigns.targeting_targetonly', compact('campaign', 'targetonly'));
        }

        $blocks = CampaignBlock::where('campaign_id', $campaign->id)->orderBy('id')->get();

        return view('campaigns.targeting', compact('campaign', 'blocks'));
    }

    /**
     * Switch between blacklist (default) and whitelist-only targeting.
     */
    public function updateTargetingMode(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $data = $request->validate([
            'blacklist_or_targetonly' => ['required', Rule::in(['blacklist', 'targetonly'])],
        ]);

        $campaign->forceFill(['whitelist_only' => $data['blacklist_or_targetonly'] === 'targetonly'])->save();
        $this->statuses->syncAds($campaign);

        return redirect()->route('campaigns.targeting', $campaign);
    }

    public function enable(Campaign $campaign): JsonResponse
    {
        return $this->setEnabled($campaign, true);
    }

    public function disable(Campaign $campaign): JsonResponse
    {
        return $this->setEnabled($campaign, false);
    }

    private function setEnabled(Campaign $campaign, bool $enabled): JsonResponse
    {
        $this->authorize('update', $campaign);

        $campaign->forceFill(['enabled' => $enabled])->save();
        $this->statuses->syncAds($campaign);

        return response()->json(['enabled' => $enabled]);
    }
}
