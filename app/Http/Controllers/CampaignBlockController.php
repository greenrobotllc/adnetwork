<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignBlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Advertiser blacklist: a campaign owner refuses a publisher site.
 */
class CampaignBlockController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'campaign_id' => ['required', 'uuid'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
        ]);

        $campaign = Campaign::findOrFail($data['campaign_id']);
        $this->authorize('update', $campaign);

        CampaignBlock::firstOrCreate(['campaign_id' => $campaign->id, 'site_id' => $data['site_id']]);

        return redirect()->route('campaigns.targeting', $campaign);
    }

    public function destroy(CampaignBlock $campaignBlock): RedirectResponse
    {
        $campaign = Campaign::findOrFail($campaignBlock->campaign_id);
        $this->authorize('update', $campaign);

        $campaignBlock->delete();

        return redirect()->route('campaigns.targeting', $campaign);
    }
}
