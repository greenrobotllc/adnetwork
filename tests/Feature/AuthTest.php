<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/home')->assertRedirect(route('login'));
        $this->get('/campaigns')->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_user_can_register(): void
    {
        $this->post('/register', [
            'name' => 'Pat Publisher',
            'email' => 'pat@example.com',
            'password' => 'correct-horse-42',
            'password_confirmation' => 'correct-horse-42',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticated();
        $user = User::where('email', 'pat@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('correct-horse-42', $user->password));
        $this->assertFalse($user->is_admin);
        $this->assertSame(0, $user->advertiser_balance);
    }

    public function test_registration_cannot_mass_assign_privileged_fields(): void
    {
        $this->post('/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'correct-horse-42',
            'password_confirmation' => 'correct-horse-42',
            'is_admin' => 1,
            'advertiser_balance' => 999999,
        ]);

        $user = User::where('email', 'mallory@example.com')->firstOrFail();
        $this->assertFalse($user->is_admin);
        $this->assertSame(0, $user->advertiser_balance);
    }

    public function test_registration_enforces_password_rules(): void
    {
        $this->post('/register', [
            'name' => 'Weak',
            'email' => 'weak@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-42']);

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-42'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $this->get('/home')->assertOk()->assertSee('Dashboard');

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-42']);

        $this->post('/login', ['email' => $user->email, 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_throttled(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-42']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        // Even the right password is refused while locked out.
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-42']);
        $this->assertGuest();
        $this->assertContains($response->status(), [302, 429]);
    }
}
