<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Site;
use App\Models\User;
use App\Models\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnectTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk-and-some-more-chars';

    private function challenge(string $verifier = self::VERIFIER): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function params(array $over = []): array
    {
        return $over + [
            'client_name' => 'GreenRobot Adserver',
            'redirect_uri' => 'https://ads.example.com/liberty-network/callback',
            'state' => 'xyz-state',
            'code_challenge' => $this->challenge(),
            'code_challenge_method' => 'S256',
        ];
    }

    /** Runs the browser part and returns the code from the redirect. */
    private function approve(User $user): string
    {
        $this->actingAs($user)->get(route('connect.authorize', $this->params()))
            ->assertOk()->assertSee('GreenRobot Adserver')->assertSee('ads.example.com');
        $response = $this->actingAs($user)->post(route('connect.approve'), $this->params(['decision' => 'approve']));
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://ads.example.com/liberty-network/callback?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('xyz-state', $q['state']);

        return $q['code'];
    }

    public function test_guests_sign_in_first_and_return_to_the_consent_page(): void
    {
        $url = route('connect.authorize', $this->params());
        $this->get($url)->assertRedirect(route('login'));
        $user = User::factory()->create();
        $back = $this->post('/login', ['email' => $user->email, 'password' => 'password'])->headers->get('Location');
        $this->assertSame(route('connect.authorize'), strtok($back, '?'));
        parse_str(parse_url($back, PHP_URL_QUERY), $query);
        $this->assertEquals($this->params(), $query);
    }

    public function test_full_connect_flow_issues_a_working_per_app_token(): void
    {
        $user = User::factory()->create(['name' => 'Andy', 'email' => 'pub@example.com']);
        $code = $this->approve($user);
        auth()->logout();

        $token = $this->postJson('/api/v1/connect/token', [
            'code' => $code, 'redirect_uri' => 'https://ads.example.com/liberty-network/callback', 'code_verifier' => self::VERIFIER,
        ])->assertOk()->assertJson(['token_type' => 'Bearer', 'publisher' => ['email' => 'pub@example.com']])->json('access_token');
        $this->assertStringStartsWith('lat_', $token);

        // Single use.
        $this->postJson('/api/v1/connect/token', [
            'code' => $code, 'redirect_uri' => 'https://ads.example.com/liberty-network/callback', 'code_verifier' => self::VERIFIER,
        ])->assertStatus(400);

        $this->getJson('/api/v1/publisher/me', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('publisher.name', 'Andy');
        $this->assertNotNull(ApiToken::query()->sole()->last_used_at);

        // Revoking from the adserver side.
        $this->deleteJson('/api/v1/connect/token', [], ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->getJson('/api/v1/publisher/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    public function test_code_exchange_requires_the_right_verifier_and_redirect_uri(): void
    {
        $user = User::factory()->create();
        $code = $this->approve($user);

        $this->postJson('/api/v1/connect/token', ['code' => $code, 'redirect_uri' => 'https://evil.example.com/cb', 'code_verifier' => self::VERIFIER])->assertStatus(400);
        $this->postJson('/api/v1/connect/token', ['code' => $code, 'redirect_uri' => 'https://ads.example.com/liberty-network/callback', 'code_verifier' => str_repeat('a', 50)])->assertStatus(400);

        $this->travel(11)->minutes();
        $this->postJson('/api/v1/connect/token', ['code' => $code, 'redirect_uri' => 'https://ads.example.com/liberty-network/callback', 'code_verifier' => self::VERIFIER])->assertStatus(400);
    }

    public function test_denying_and_unsafe_redirects(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('connect.approve'), $this->params(['decision' => 'deny']))
            ->assertRedirect('https://ads.example.com/liberty-network/callback?error=access_denied&state=xyz-state');

        $this->actingAs($user)->get(route('connect.authorize', $this->params(['redirect_uri' => 'http://ads.example.com/cb'])))->assertStatus(422);
        $this->actingAs($user)->get(route('connect.authorize', $this->params(['redirect_uri' => 'javascript:alert(1)'])))->assertSessionHasErrors('redirect_uri');
        $this->actingAs($user)->get(route('connect.authorize', $this->params(['code_challenge_method' => 'plain'])))->assertSessionHasErrors('code_challenge_method');
        // Local development adservers may use plain http.
        $this->actingAs($user)->get(route('connect.authorize', $this->params(['redirect_uri' => 'http://127.0.0.1:8002/liberty-network/callback'])))->assertOk();
    }

    public function test_connected_apps_create_apps_and_rewarded_units(): void
    {
        $user = User::factory()->create();
        [, $token] = ApiToken::issue($user, 'Adserver');
        $auth = ['Authorization' => "Bearer {$token}"];

        $site = $this->postJson('/api/v1/publisher/sites', ['name' => 'Pirates', 'url' => 'https://apps.apple.com/app/id1', 'platform' => 'macos'], $auth)
            ->assertCreated()->assertJsonPath('site.approval_status', 'pending')->json('site');

        $unit = $this->postJson("/api/v1/publisher/sites/{$site['id']}/units", [
            'name' => 'Extra gold', 'format' => 'rewarded', 'reward_type' => 'gold', 'reward_amount' => 100,
        ], $auth)->assertCreated()->json('unit');
        $this->assertMatchesRegularExpression('/^ru_[a-z0-9]{20}$/', $unit['key']);
        $this->assertSame([false, 'gold', 100], [$unit['approved'], $unit['reward_type'], $unit['reward_amount']]);
        $this->assertSame(Widget::query()->where('public_key', $unit['key'])->sole()->secret, $unit['callback_secret']);

        $this->getJson('/api/v1/publisher/sites', $auth)->assertJsonPath('sites.0.units.0.key', $unit['key'])
            ->assertJsonMissingPath('sites.0.units.0.callback_secret'); // only in the create response

        // Validation and ownership.
        $this->postJson('/api/v1/publisher/sites', ['name' => 'X', 'url' => 'nope', 'platform' => 'toaster'], $auth)
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'url', 'platform']);
        $theirs = Site::factory()->create();
        $this->postJson("/api/v1/publisher/sites/{$theirs->id}/units", ['name' => 'Steal', 'format' => 'rewarded'], $auth)->assertNotFound();
        $this->postJson("/api/v1/publisher/sites/{$site['id']}/units", ['name' => 'Bad cb', 'format' => 'rewarded', 'callback_url' => 'https://10.0.0.1/x'], $auth)
            ->assertJsonValidationErrors('callback_url');
        $this->assertSame(1, Widget::query()->count());
    }

    public function test_account_page_lists_and_revokes_connected_apps(): void
    {
        $user = User::factory()->create();
        [$model, $token] = ApiToken::issue($user, 'GreenRobot Adserver (ads.example.com)');

        $this->actingAs($user)->get(route('account'))->assertSee('GreenRobot Adserver (ads.example.com)');
        $this->actingAs(User::factory()->create())->post(route('account.tokens.revoke', $model->id))->assertNotFound();
        $this->actingAs($user)->post(route('account.tokens.revoke', $model->id))->assertRedirect(route('account'));

        $this->getJson('/api/v1/publisher/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    public function test_consent_page_csp_allows_only_the_connecting_apps_origin(): void
    {
        config(['app.debug' => false]);
        $csp = $this->actingAs(User::factory()->create())->get(route('connect.authorize', $this->params()))
            ->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("form-action 'self' https://checkout.stripe.com https://ads.example.com", $csp);

        $other = $this->get(route('account'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('ads.example.com', $other);
    }
}
