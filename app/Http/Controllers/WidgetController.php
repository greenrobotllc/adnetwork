<?php

namespace App\Http\Controllers;

use App\Http\Requests\WidgetRequest;
use App\Models\RewardedDailyReport;
use App\Models\Site;
use App\Models\Widget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Widgets are a publisher's ad units (placements) on a site.
 */
class WidgetController extends Controller
{
    public function index(Request $request): View
    {
        $widgets = $request->user()->widgets()->with('site')->orderBy('created_at')->get();

        return view('widget.index', compact('widgets'));
    }

    public function create(Request $request): View
    {
        $site = Site::findOrFail((string) $request->query('sid'));
        $this->authorize('update', $site);

        return view('widget.create', ['widget' => new Widget, 'site' => $site]);
    }

    public function store(WidgetRequest $request): RedirectResponse
    {
        $site = Site::findOrFail($request->validated('sid'));
        $this->authorize('update', $site);

        $widget = new Widget(['name' => $request->validated('name')]);
        if ($request->validated('format') === Widget::FORMAT_REWARDED) {
            $widget->format = Widget::FORMAT_REWARDED;
            $widget->fill($this->rewardFields($request));
        }
        $widget->user_id = $site->user_id;
        $widget->site_id = $site->id;
        $widget->status = 'approved';
        $widget->save();

        return redirect()->route('widgets.show', $widget)->with('status', 'Widget created.');
    }

    public function show(Widget $widget): View
    {
        $this->authorize('view', $widget);

        $widget->load('site');
        $adUrl = route('ads.random', ['wid' => $widget->id]);
        $rewardedStats = $widget->isRewarded()
            ? RewardedDailyReport::forWidget($widget->id, days: 7)
            : null;

        return view('widget.show', compact('widget', 'adUrl', 'rewardedStats'));
    }

    public function edit(Widget $widget): View
    {
        $this->authorize('update', $widget);

        return view('widget.edit', ['widget' => $widget, 'site' => $widget->site]);
    }

    public function update(WidgetRequest $request, Widget $widget): RedirectResponse
    {
        $this->authorize('update', $widget);

        $widget->update(['name' => $request->validated('name')]
            + ($widget->isRewarded() ? $this->rewardFields($request) : []));

        return redirect()->route('widgets.show', $widget)->with('status', 'Widget saved.');
    }

    public function destroy(Widget $widget): RedirectResponse
    {
        $this->authorize('delete', $widget);

        $siteId = $widget->site_id;
        $widget->delete();

        return redirect()->route('sites.content', $siteId)->with('status', 'Widget deleted.');
    }

    /** @return array<string, mixed> */
    private function rewardFields(WidgetRequest $request): array
    {
        return [
            'reward_type' => $request->validated('reward_type') ?: 'coins',
            'reward_amount' => (int) ($request->validated('reward_amount') ?: 1),
            'rewards_per_device_per_day' => (int) ($request->validated('rewards_per_device_per_day') ?: 20),
            'callback_url' => $request->validated('callback_url'),
        ];
    }

    public function rotateSecret(Widget $widget): RedirectResponse
    {
        $this->authorize('update', $widget);
        abort_unless($widget->isRewarded(), 404);
        $widget->rotateSecret();

        return redirect()->route('widgets.show', $widget)->with('status', 'Secret rotated. Update your reward callback verifier.');
    }
}
