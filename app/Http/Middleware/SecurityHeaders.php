<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline security headers. Ad display routes are excluded from
 * framing restrictions because publishers embed them cross-origin in
 * iframes / WebViews; they get a locked-down CSP instead (no scripts).
 */
class SecurityHeaders
{
    /**
     * Routes whose responses must remain embeddable on any origin.
     *
     * @var list<string>
     */
    public const EMBEDDABLE_ROUTES = ['ads.random', 'ads.click'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->routeIs(...self::EMBEDDABLE_ROUTES)) {
            $headers->remove('X-Frame-Options');
            $headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");

            return $response;
        }

        $headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Debug error pages rely on inline scripts; only enforce CSP otherwise.
        if (! config('app.debug') && ! $headers->has('Content-Security-Policy')) {
            // The Connect consent page posts, then redirects to the app being connected.
            $extra = (string) $request->attributes->get('csp_form_action', '');
            $headers->set('Content-Security-Policy', self::policy($extra !== '' ? [$extra] : []));
        }

        return $response;
    }

    /** @param list<string> $extraFormAction additional origins forms may submit/redirect to */
    public static function policy(array $extraFormAction = []): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' https: data:",
            "frame-src 'self'",
            trim("form-action 'self' https://checkout.stripe.com ".implode(' ', $extraFormAction)),
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
    }
}
