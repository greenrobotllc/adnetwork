<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdRequest;
use App\Models\Ad;
use App\Models\Campaign;
use App\Services\CampaignStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdController extends Controller
{
    public function __construct(private readonly CampaignStatus $statuses) {}

    public function create(Request $request): View
    {
        $campaign = Campaign::findOrFail((string) $request->query('cid'));
        $this->authorize('update', $campaign);

        $ad = new Ad;

        return view('ads.create', compact('campaign', 'ad'));
    }

    public function store(AdRequest $request): RedirectResponse
    {
        $campaign = Campaign::findOrFail($request->validated('campaign_id'));
        $this->authorize('update', $campaign);

        $ad = new Ad($request->safe()->only(['url', 'headline', 'brand_name']));
        if ($request->hasFile('image')) {
            $ad->image_url = $request->file('image')->store('images', config('filesystems.default'));
        }
        $this->fillRewarded($request, $ad, $campaign);
        $ad->user_id = $request->user()->id;
        $ad->campaign_id = $campaign->id;
        $ad->status = Ad::STATUS_PENDING;
        $ad->enabled = true;
        $ad->fillFromCampaign($campaign)->save();

        $this->statuses->refresh($campaign);

        return redirect()->route('campaigns.content', $campaign)
            ->with('status', 'Ad submitted for review.');
    }

    public function show(Ad $ad): View
    {
        $this->authorize('view', $ad);

        return view('ads.show', compact('ad'));
    }

    public function edit(Ad $ad): View
    {
        $this->authorize('update', $ad);

        $campaign = $ad->campaign;

        return view('ads.edit', compact('ad', 'campaign'));
    }

    public function update(AdRequest $request, Ad $ad): RedirectResponse
    {
        $this->authorize('update', $ad);

        $ad->fill($request->safe()->only(['url', 'headline', 'brand_name']));

        if ($request->hasFile('image')) {
            $ad->image_url = $request->file('image')->store('images', config('filesystems.default'));
        }
        $this->fillRewarded($request, $ad, $ad->campaign);

        // Any change to a creative sends it back to review.
        $ad->status = Ad::STATUS_PENDING;
        $ad->save();

        $this->statuses->refresh($ad->campaign);

        return redirect()->route('campaigns.content', $ad->campaign_id)
            ->with('status', 'Ad updated and resubmitted for review.');
    }

    public function destroy(Ad $ad): RedirectResponse
    {
        $this->authorize('delete', $ad);

        $campaign = $ad->campaign;
        $ad->delete();

        if ($campaign) {
            $this->statuses->refresh($campaign);
        }

        return redirect()->route('campaigns.content', $ad->campaign_id)->with('status', 'Ad deleted.');
    }

    public function enable(Ad $ad): JsonResponse
    {
        return $this->setEnabled($ad, true);
    }

    public function disable(Ad $ad): JsonResponse
    {
        return $this->setEnabled($ad, false);
    }

    private function setEnabled(Ad $ad, bool $enabled): JsonResponse
    {
        $this->authorize('update', $ad);

        $ad->forceFill(['enabled' => $enabled])->save();

        return response()->json(['enabled' => $enabled]);
    }

    /** Rewarded creatives: the media file and its timings. */
    private function fillRewarded(AdRequest $request, Ad $ad, Campaign $campaign): void
    {
        if (! $campaign->isRewarded()) {
            return;
        }
        $ad->format = Campaign::FORMAT_REWARDED;
        $ad->forceFill($request->safe()->only(['duration_seconds', 'min_view_seconds', 'body', 'cta',
            'url_ios', 'url_android', 'url_macos', 'url_windows']));

        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $ad->media_path = $file->store('creatives', config('filesystems.default'));
            $ad->media_type = $file->getMimeType();
            $ad->media_kind = str_starts_with((string) $ad->media_type, 'video/') ? 'video' : 'image';
        }
    }
}
