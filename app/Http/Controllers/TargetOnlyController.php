<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\TargetOnly;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Advertiser whitelist entries for whitelist-only ("target only") campaigns.
 */
class TargetOnlyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'campaign_id' => ['required', 'uuid'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
        ]);

        $campaign = Campaign::findOrFail($data['campaign_id']);
        $this->authorize('update', $campaign);

        TargetOnly::firstOrCreate(['campaign_id' => $campaign->id, 'site_id' => $data['site_id']]);

        return redirect()->route('campaigns.targeting', $campaign);
    }

    public function destroy(TargetOnly $targetonly): RedirectResponse
    {
        $campaign = Campaign::findOrFail($targetonly->campaign_id);
        $this->authorize('update', $campaign);

        $targetonly->delete();

        return redirect()->route('campaigns.targeting', $campaign);
    }
}
