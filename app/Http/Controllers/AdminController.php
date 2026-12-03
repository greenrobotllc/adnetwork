<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\CreditAdjustment;
use App\Models\Site;
use App\Models\User;
use App\Services\CampaignStatus;
use App\Services\ExchangeCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ad and site review queue, and exchange credit grants. Routes are behind
 * the "admin" gate (users.is_admin) and every state change is a
 * CSRF-protected POST.
 */
class AdminController extends Controller
{
    public function __construct(
        private readonly CampaignStatus $statuses,
        private readonly ExchangeCredits $credits,
    ) {}

    public function index(Request $request): View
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
            'members' => User::query()
                ->when(trim((string) $request->query('member')) !== '', function ($q) use ($request) {
                    $term = '%'.addcslashes(trim((string) $request->query('member')), '%_\\').'%';
                    $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
                })
                ->orderBy('name')
                ->paginate(50, ['id', 'name', 'email', 'exchange_credit_micros'], 'members_page')
                ->withQueryString()
                ->fragment('credits'),
            'adjustments' => CreditAdjustment::with(['user:id,name', 'admin:id,name'])->latest('id')->limit(25)->get(),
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

    /** Grant (positive) or revoke (negative) exchange credits. */
    public function adjustCredits(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'credits' => ['required', 'numeric', 'decimal:0,2', 'between:-1000000,1000000', 'not_in:0'],
            'note' => ['nullable', 'string', 'max:191'],
        ]);

        $applied = $this->credits->adjust($user, ExchangeCredits::toMicros((float) $data['credits']), $request->user(), $data['note'] ?? null);

        $message = $applied === 0
            ? "{$user->name} has no credits to revoke."
            : ($applied > 0 ? 'Granted ' : 'Revoked ').ExchangeCredits::format(abs($applied))." credits for {$user->name}.";

        return redirect()->route('admin.index')->with('status', $message);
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
        // One transaction: if the starter grant fails, the site stays as it was and can be approved again.
        DB::transaction(function () use ($site, $status) {
            $site->forceFill(['approval_status' => $status])->save();

            if ($status === Site::STATUS_APPROVED) {
                $this->credits->grantStarter($site->user_id);
            }
        });

        return redirect()->route('admin.index')->with('status', "Site {$status}.");
    }
}
