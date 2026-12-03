<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates publisher API requests (route middleware alias "publisher.api").
 *
 * Preferred:  Authorization: Bearer <api key or per-app token (lat_…)>
 * Legacy:     ?user_id=<uuid>&publisher_api_key=<api key>   (kept for old
 *             integrations; discouraged because query strings get logged)
 *
 * Keys are stored as sha256 hashes and compared with hash_equals(). Every
 * failure returns the same 401 so user ids cannot be enumerated.
 */
class AuthenticatePublisherApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (! $plain) {
            $legacy = $request->query('publisher_api_key');
            $plain = is_string($legacy) ? $legacy : null;
        }

        if (! is_string($plain) || $plain === '' || strlen($plain) > 255) {
            return $this->unauthorized();
        }

        // Per-app tokens issued by the Connect flow (or created on the Account page).
        if (str_starts_with($plain, 'lat_') && ($token = ApiToken::findActive($plain)) && $token->user) {
            if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(5))) {
                $token->forceFill(['last_used_at' => now()])->saveQuietly();
            }
            $request->attributes->set('api_token', $token);

            return $this->authenticated($request, $next, $token->user);
        }

        $userId = $request->query('user_id');

        $user = is_string($userId) && $userId !== ''
            ? (Str::isUuid($userId) ? User::find($userId) : null)
            : User::where('api_key', User::hashApiKey($plain))->first();

        if (! $user || ! $user->apiKeyMatches($plain)) {
            return $this->unauthorized();
        }

        return $this->authenticated($request, $next, $user);
    }

    private function authenticated(Request $request, Closure $next, User $user): Response
    {
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response("Unauthorized\n", 401, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'WWW-Authenticate' => 'Bearer',
        ]);
    }
}
