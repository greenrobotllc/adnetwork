<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\QueuedResetPassword as ResetPassword;
use App\Notifications\QueuedVerifyEmail as VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Email confirmation for new accounts, change password, change email, and
 * password reset end to end.
 */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password'; // UserFactory

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function verifyUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    public function test_new_accounts_must_confirm_their_email_before_using_the_app(): void
    {
        $this->post('/register', [
            'name' => 'Pat', 'email' => 'pat@example.com',
            'password' => 'correct-horse-42', 'password_confirmation' => 'correct-horse-42',
        ]);
        $user = User::where('email', 'pat@example.com')->sole();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('home'))->assertRedirect(route('verification.notice'));
        $this->get(route('campaigns.index'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('pat@example.com');

        $this->get($this->verifyUrl($user))->assertRedirect(route('campaigns.index'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('home'))->assertOk();
    }

    public function test_confirmation_links_are_bound_to_the_account_and_signed(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        // Someone else's link, an unsigned link, and a link for an old address are all refused.
        $this->actingAs($user)->get($this->verifyUrl($other))->assertForbidden();
        $this->actingAs($user)->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->actingAs($user)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('old@example.com')]))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_connect_continues_after_confirming(): void
    {
        $user = User::factory()->unverified()->create();
        // Alphabetical: Laravel stores the intended URL with its query sorted.
        $connect = route('connect.authorize', ['client_name' => 'Adserver', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256', 'redirect_uri' => 'https://ads.example.com/cb', 'state' => 's']);

        $this->actingAs($user)->get($connect)->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get($this->verifyUrl($user))->assertRedirect($connect);
    }

    public function test_resend_and_fixing_a_mistyped_address(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'typo@exmaple.com']);

        $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);

        $this->actingAs($user)->put(route('account.email'), ['email' => 'right@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->actingAs($user)->put(route('account.email'), ['email' => 'right@example.com', 'current_password' => self::PASSWORD])
            ->assertRedirect(route('verification.notice'));

        $user->refresh();
        $this->assertSame(['right@example.com', null, null], [$user->email, $user->pending_email, $user->email_verified_at]);
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    public function test_change_password(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        config(['session.driver' => 'database']);

        $this->actingAs($user)->put(route('account.password'), ['current_password' => 'nope', 'password' => 'brand-new-pass-7', 'password_confirmation' => 'brand-new-pass-7'])
            ->assertSessionHasErrors('current_password');
        $this->actingAs($user)->put(route('account.password'), ['current_password' => self::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');

        $oldRemember = $user->remember_token;
        $oldHash = $user->getAuthPassword();
        $this->actingAs($user)->put(route('account.password'), ['current_password' => self::PASSWORD, 'password' => 'brand-new-pass-7', 'password_confirmation' => 'brand-new-pass-7'])
            ->assertRedirect(route('account'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass-7', $user->password));
        $this->assertNotSame($oldRemember, $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertAuthenticatedAs($user);

        // With any session driver: a session still holding the old password hash is signed out.
        config(['session.driver' => 'array']);
        $this->app['auth']->forgetGuards();
        $this->withSession(['password_hash_web' => $oldHash])->actingAs($user->fresh())
            ->get(route('home'))->assertRedirect(route('login'));
        Notification::assertSentTo($user, AccountSecurityNotice::class);
    }

    public function test_change_email_waits_for_the_link_sent_to_the_new_address(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($user)->put(route('account.email'), ['email' => 'taken@example.com', 'current_password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->actingAs($user)->put(route('account.email'), ['email' => 'old@example.com', 'current_password' => self::PASSWORD])->assertSessionHasErrors('email');

        $this->actingAs($user)->put(route('account.email'), ['email' => 'new@example.com', 'current_password' => self::PASSWORD])->assertRedirect(route('account'));
        $user->refresh();
        $this->assertSame(['old@example.com', 'new@example.com'], [$user->email, $user->pending_email]);

        // The link actually in the email sent to the new address.
        $link = null;
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmNewEmail::class, function (ConfirmNewEmail $n, $channels, $notifiable) use (&$link) {
            $link = $n->toMail($notifiable)->actionUrl;

            return $notifiable->routes['mail'] === 'new@example.com';
        });
        $this->assertStringContainsString('/account/email/confirm/', $link);

        // Another member cannot use the link.
        $this->actingAs(User::factory()->create())->get($link)->assertRedirect(route('account'));
        $this->assertSame('old@example.com', $user->fresh()->email);

        $this->actingAs($user)->get($link)->assertRedirect(route('account'));
        $user->refresh();
        $this->assertSame(['new@example.com', null], [$user->email, $user->pending_email]);
        Notification::assertSentTo(new AnonymousNotifiable, AccountSecurityNotice::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'old@example.com');

        // The link only works once.
        $this->actingAs($user)->get($link)->assertSessionHasErrors('email');
    }

    public function test_an_older_email_change_link_stops_working(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $user->forceFill(['pending_email' => 'first@example.com'])->save();
        $first = ConfirmNewEmail::url($user, 'first@example.com');
        $user->forceFill(['pending_email' => 'second@example.com'])->save();

        $this->actingAs($user)->get($first)->assertSessionHasErrors('email');
        $this->assertSame('old@example.com', $user->fresh()->email);

        $this->actingAs($user)->post(route('account.email.cancel'))->assertRedirect(route('account'));
        $this->assertNull($user->fresh()->pending_email);
    }

    public function test_password_reset_end_to_end_also_confirms_the_email(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'pat@example.com']);

        $this->post(route('password.email'), ['email' => 'pat@example.com'])->assertSessionHasNoErrors();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => 'pat@example.com']))->assertOk();
        $this->post(route('password.update'), ['token' => $token, 'email' => 'pat@example.com', 'password' => 'brand-new-pass-7', 'password_confirmation' => 'brand-new-pass-7'])
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass-7', $user->password));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_account_page_shows_the_security_forms(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['pending_email' => 'next@example.com'])->save();

        $this->actingAs($user)->get(route('account'))->assertOk()
            ->assertSee('Sign-in and security')->assertSee('Change password')->assertSee('next@example.com');
    }
}
