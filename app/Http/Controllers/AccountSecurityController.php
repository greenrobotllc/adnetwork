<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Notifications\ConfirmNewEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Change password and change email, both confirmed with the current password.
 *
 * - A new password signs out the member's other sessions and "remember me"
 *   logins, and the account's address is told about the change.
 * - A new email waits in pending_email until a link sent to it is opened; then
 *   the old address is told. A member who has not confirmed their first
 *   address yet (a typo at sign-up) just replaces it and gets a new link.
 */
class AccountSecurityController extends Controller
{
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'max:1024', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        /** @var User $user */
        $user = $request->user();
        $remembered = $request->hasCookie(Auth::guard()->getRecallerName());

        $user->forceFill([
            'password' => $request->input('password'),
            'remember_token' => Str::random(60), // other devices' "remember me" cookies stop working
        ])->save();

        $this->endOtherSessions($request, $user);
        Auth::login($user, $remembered);
        $request->session()->regenerate();

        $user->notify(new AccountSecurityNotice(AccountSecurityNotice::PASSWORD_CHANGED));

        return redirect()->route('account')->with('status', 'Password changed. Other devices were signed out.');
    }

    public function requestEmailChange(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::notIn([$user->email]), Rule::unique('users', 'email')],
            'current_password' => ['required', 'string', 'current_password'],
        ], ['email.not_in' => 'That is already your email address.']);

        if (! $user->hasVerifiedEmail()) {
            $user->forceFill(['email' => $data['email'], 'pending_email' => null])->save();
            $user->sendEmailVerificationNotification();

            return redirect()->route('verification.notice')->with('status', "Address changed. We sent a confirmation link to {$data['email']}.");
        }

        $user->forceFill(['pending_email' => $data['email']])->save();
        Notification::route('mail', $data['email'])->notify(new ConfirmNewEmail($user, $data['email']));

        return redirect()->route('account')->with('status', "We sent a link to {$data['email']}. Your email changes when you open it.");
    }

    public function cancelEmailChange(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return redirect()->route('account')->with('status', 'Email change cancelled.');
    }

    public function confirmEmailChange(Request $request, string $user, string $hash): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $pending = (string) $member->pending_email;

        if ($member->id !== $user || $pending === '' || ! hash_equals(sha1($pending), $hash)) {
            return redirect()->route('account')->withErrors(['email' => 'That link is not valid for this account any more. Ask for a new one below.']);
        }
        if (User::query()->where('email', $pending)->whereKeyNot($member->id)->exists()) {
            $member->forceFill(['pending_email' => null])->save();

            return redirect()->route('account')->withErrors(['email' => 'That address is now used by another account.']);
        }

        $old = $member->email;
        $member->forceFill(['email' => $pending, 'pending_email' => null, 'email_verified_at' => now()])->save();
        Notification::route('mail', $old)->notify(new AccountSecurityNotice(AccountSecurityNotice::EMAIL_CHANGED, $pending));

        return redirect()->route('account')->with('status', "Your email is now {$pending}.");
    }

    /**
     * Ends the member's other sessions right away when sessions live in the
     * database. With any driver, the auth.session middleware also signs out a
     * session on its next request, because it still holds the old password hash.
     */
    private function endOtherSessions(Request $request, User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }
}
