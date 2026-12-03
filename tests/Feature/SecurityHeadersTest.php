<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_pages_send_security_headers(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('home'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_session_cookie_flags(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertFalse(config('app.debug'));
    }

    public function test_only_the_stripe_webhook_is_csrf_exempt(): void
    {
        $excluded = app(PreventRequestForgery::class)->getExcludedPaths();

        $this->assertSame(['stripe/webhook'], $excluded);
        // Unsigned webhook calls are rejected by the signature check instead.
        $this->post('/stripe/webhook', [])->assertStatus(400);
    }
}
