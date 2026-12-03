<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\ConnectCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * "Connect with Liberty": lets an app (typically a GreenRobot adserver) get a
 * publisher API token without the publisher copying keys around. OAuth 2
 * authorization-code style with PKCE (S256):
 *
 *   GET  /connect/authorize?client_name=&redirect_uri=&state=&code_challenge=&code_challenge_method=S256
 *        → sign in / sign up → consent page
 *   POST /connect/authorize                → redirect_uri?code=…&state=…
 *   POST /api/v1/connect/token {code, redirect_uri, code_verifier}
 *        → {access_token, token_type: "Bearer", publisher, network}
 *   DELETE /api/v1/connect/token (Bearer)  → revokes that token (adserver "Disconnect")
 */
class ConnectController extends Controller
{
    public const CODE_TTL_MINUTES = 10;

    public function authorizeForm(Request $request): View|RedirectResponse
    {
        $params = $this->validateParams($request);

        // Approving posts here and then redirects to the connecting app: allow exactly its origin.
        $parts = parse_url($params['redirect_uri']);
        $request->attributes->set('csp_form_action', $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));

        return view('connect.authorize', $params + [
            'redirectHost' => parse_url($params['redirect_uri'], PHP_URL_HOST),
            'user' => $request->user(),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $params = $this->validateParams($request);

        if ($request->input('decision') !== 'approve') {
            return redirect()->away($this->withQuery($params['redirect_uri'], ['error' => 'access_denied', 'state' => $params['state']]));
        }

        $code = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        ConnectCode::query()->create([
            'user_id' => $request->user()->id,
            'code_hash' => hash('sha256', $code),
            'client_name' => $params['client_name'],
            'redirect_uri' => $params['redirect_uri'],
            'code_challenge' => $params['code_challenge'],
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        return redirect()->away($this->withQuery($params['redirect_uri'], ['code' => $code, 'state' => $params['state']]));
    }

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'redirect_uri' => ['required', 'string', 'max:2048'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128', 'regex:/^[A-Za-z0-9._~-]+$/'],
        ]);
        $invalid = fn () => response()->json(['error' => 'invalid_grant'], 400);

        $result = DB::transaction(function () use ($data) {
            $code = ConnectCode::query()->where('code_hash', hash('sha256', $data['code']))->lockForUpdate()->first();
            if (! $code || $code->used_at || $code->expires_at->isPast()
                || ! hash_equals($code->redirect_uri, $data['redirect_uri'])) {
                return null;
            }
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=');
            if (! hash_equals($code->code_challenge, $challenge)) {
                return null;
            }
            $code->forceFill(['used_at' => now()])->save();
            $user = User::query()->find($code->user_id);
            if (! $user) {
                return null;
            }
            $host = parse_url($code->redirect_uri, PHP_URL_HOST);

            return [$user, ApiToken::issue($user, "{$code->client_name} ({$host})")[1]];
        });

        if ($result === null) {
            return $invalid();
        }
        [$user, $plain] = $result;

        return response()->json([
            'access_token' => $plain,
            'token_type' => 'Bearer',
            'publisher' => ['name' => $user->name, 'email' => $user->email],
            'network' => ['name' => config('app.name'), 'url' => url('/')],
        ]);
    }

    public function revokeSelf(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        if (! $token instanceof ApiToken) {
            return response()->json(['error' => 'Only per-app tokens can be revoked this way.'], 400);
        }
        $token->revoke();

        return response()->json(['revoked' => true]);
    }

    /** @return array{client_name: string, redirect_uri: string, state: string, code_challenge: string} */
    private function validateParams(Request $request): array
    {
        $data = $request->validate([
            'client_name' => ['required', 'string', 'max:80'],
            'redirect_uri' => ['required', 'string', 'max:2048', 'url:https,http'],
            'state' => ['required', 'string', 'max:255'],
            'code_challenge' => ['required', 'string', 'min:43', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'code_challenge_method' => ['required', 'in:S256'],
        ]);

        // Plain http only for local development hosts.
        $parts = parse_url($data['redirect_uri']);
        $host = strtolower($parts['host'] ?? '');
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.test') || str_ends_with($host, '.localhost');
        abort_if(($parts['scheme'] ?? '') !== 'https' && ! $local, 422, 'redirect_uri must use https.');
        abort_if(isset($parts['fragment']) || isset($parts['user']), 422, 'Invalid redirect_uri.');

        return [
            'client_name' => $data['client_name'],
            'redirect_uri' => $data['redirect_uri'],
            'state' => $data['state'],
            'code_challenge' => $data['code_challenge'],
        ];
    }

    /** @param array<string, string> $query */
    private function withQuery(string $url, array $query): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);
    }
}
