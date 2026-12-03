<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Heads-up to the account's (old) address after its password or email changed,
 * so an unexpected change is noticed.
 */
class AccountSecurityNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public const PASSWORD_CHANGED = 'password';

    public const EMAIL_CHANGED = 'email';

    public function __construct(private readonly string $what, private readonly ?string $newEmail = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $mail = (new MailMessage)->subject($this->what === self::PASSWORD_CHANGED
            ? "Your {$app} password was changed"
            : "Your {$app} email address was changed");

        $mail = $this->what === self::PASSWORD_CHANGED
            ? $mail->line("The password of your {$app} account was just changed, and other devices were signed out.")
            : $mail->line("The email address of your {$app} account was changed to {$this->maskedNewEmail()}. Future emails go there.");

        return $mail
            ->line('If this was you, there is nothing to do.')
            ->line('If it was not, reset your password right away and contact support.')
            ->action('Reset password', route('password.request'));
    }

    /** "an•••@example.com": enough to recognise, not a full address in someone else's inbox. */
    private function maskedNewEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', (string) $this->newEmail, 2), 2, '');

        return mb_substr($local, 0, 2).'•••@'.$domain;
    }
}
