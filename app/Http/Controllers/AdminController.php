<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\Site;
use App\Services\CampaignStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Ad and site review queue. Routes are behind the "admin" gate
 * (users.is_admin) and every state change is a CSRF-protected POST.
 */
class AdminController extends Controller
{
    public function __construct(private readonly CampaignStatus $statuses) {}

    public function index(): View
    {
        $ads = Ad::orderBy('created_at')->get()->groupBy('status');
        $sites = Site::orderBy('created_at')->get()->groupBy('approval_status');

        return view('admin.index', [
            'pending_ads' => $ads->get(Ad::STATUS_PENDING, collect()),
            'approved_ads' => $ads->get(Ad::STATUS_APPROVED, collect()),
            'denied_ads' => $ads->get(Ad::STATUS_DENIED, collect()),
            'pending_sites' => $sites->get(Site::STATUS_PENDING, collect()),
            'approved_sites' => $sites->get(Site::STATUS_APPROVED, collect()),
            'denied_sites' => $sites->get(Site::STATUS_DENIED, collect()),
        ]);
    }

    public function approveAd(Ad $ad): RedirectResponse
    {
        return $this->setAdStatus($ad, Ad::STATUS_APPROVED);
    }

    public function denyAd(Ad $ad): RedirectResponse
    {
        return $this->setAdStatus($ad, Ad::STATUS_DENIED);
    }

    public function resetAd(Ad $ad): RedirectResponse
    {
        return $this->setAdStatus($ad, Ad::STATUS_PENDING);
    }

    public function approveSite(Site $site): RedirectResponse
    {
        return $this->setSiteStatus($site, Site::STATUS_APPROVED);
    }

    public function denySite(Site $site): RedirectResponse
    {
        return $this->setSiteStatus($site, Site::STATUS_DENIED);
    }

    public function resetSite(Site $site): RedirectResponse
    {
        return $this->setSiteStatus($site, Site::STATUS_PENDING);
    }

    private function setAdStatus(Ad $ad, string $status): RedirectResponse
    {
        $ad->forceFill(['status' => $status])->save();

        if ($ad->campaign) {
            $this->statuses->refresh($ad->campaign);
        }

        return redirect()->route('admin.index')->with('status', "Ad {$status}.");
    }

    private function setSiteStatus(Site $site, string $status): RedirectResponse
    {
        $site->forceFill(['approval_status' => $status])->save();

        return redirect()->route('admin.index')->with('status', "Site {$status}.");
    }
}
