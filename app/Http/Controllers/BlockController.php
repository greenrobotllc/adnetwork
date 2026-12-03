<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Publisher blocks: a site owner refuses ads from a campaign.
 */
class BlockController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'campaign_id' => ['required', 'uuid', 'exists:campaigns,id'],
        ]);

        $site = Site::findOrFail($data['site_id']);
        $this->authorize('update', $site);

        Block::firstOrCreate(['site_id' => $site->id, 'campaign_id' => $data['campaign_id']]);

        return redirect()->route('sites.targeting', $site);
    }

    public function destroy(Block $block): RedirectResponse
    {
        $site = Site::findOrFail($block->site_id);
        $this->authorize('update', $site);

        $block->delete();

        return redirect()->route('sites.targeting', $site);
    }
}
