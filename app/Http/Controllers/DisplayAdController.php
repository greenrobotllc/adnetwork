<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\Widget;
use App\Services\AdAccounting;
use App\Services\AdSelector;
use App\Services\GeoLocator;
use App\Support\DeviceContext;
use App\Support\DeviceDetector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public, unauthenticated ad serving used by publisher iframes and the
 * mobile SDKs.
 *
 *  GET /ads/randomad?wid={widget}  -> HTML creative with a signed click URL
 *  GET /ads/click?aid&wid&imp&expires&signature -> bills once, redirects to
 *      the ad's stored destination (never a URL taken from the request)
 */
class DisplayAdController extends Controller
{
    public function random(
        Request $request,
        AdSelector $selector,
        DeviceDetector $detector,
        GeoLocator $geo,
        AdAccounting $accounting,
    ): Response {
        $widgetId = $request->query('wid');

        if (! is_string($widgetId) || ! Str::isUuid($widgetId)) {
            return $this->noAd();
        }

        $widget = Widget::with('site')->find($widgetId);

        // Ads are only served on sites an admin has approved.
        // Rewarded units are served by the rewarded API, never as banners.
        if (! $widget || $widget->isRewarded() || ! $widget->site || ! $widget->site->isApproved()) {
            return $this->noAd();
        }

        $device = $detector->detect($request->userAgent());
        $ad = $selector->select($widget, $device, $geo->countryCode($request));

        if (! $ad) {
            return $this->noAd();
        }

        $accounting->recordImpression($ad, $widget);

        $clickUrl = URL::temporarySignedRoute(
            'ads.click',
            now()->addMinutes((int) config('adnetwork.click_url_ttl_minutes', 1440)),
            ['aid' => $ad->id, 'wid' => $widget->id, 'imp' => (string) Str::uuid()],
        );

        $view = match ($device->type) {
            DeviceContext::DESKTOP => 'ads.show_noframe_desktop',
            DeviceContext::TABLET => 'ads.show_noframe_ipad',
            default => 'ads.show_noframe_iphone',
        };

        return response()
            ->view($view, ['ad' => $ad, 'clickUrl' => $clickUrl, 'imageSrc' => $ad->imageSrc()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function click(Request $request, AdAccounting $accounting): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'This ad link is invalid or has expired.');
        }

        $ad = Ad::find((string) $request->query('aid'));
        $widget = Widget::with('site')->find((string) $request->query('wid'));
        $impressionId = (string) $request->query('imp');

        if (! $ad || ! $widget || ! $widget->site || ! Str::isUuid($impressionId)) {
            abort(404);
        }

        $destination = $ad->destinationUrl();

        if (! $destination) {
            abort(404);
        }

        $accounting->recordClick($ad, $widget, $impressionId, $request->ip());

        return redirect()->away($destination);
    }

    private function noAd(): Response
    {
        return response('', 200)->header('Cache-Control', 'no-store, private');
    }
}
