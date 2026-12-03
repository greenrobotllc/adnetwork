<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Sent to the new address when a member changes their email. The change only
 * happens when they open the link (signed, expires after an hour, and bound to
 * the exact pending address so an older link stops working).
 */
class ConfirmNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public const EXPIRE_MINUTES = 60;

    /** $email is the address this message goes to; the link confirms exactly that address. */
    public function __construct(private readonly User $user, private readonly string $email) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->line('You asked to change the email address of your '.config('app.name').' account to this one.')
            ->action('Confirm new email', self::url($this->user, $this->email))
            ->line('This link expires in '.self::EXPIRE_MINUTES.' minutes. If you did not ask for this, ignore this email: nothing changes.');
    }

    public static function url(User $user, string $email): string
    {
        return URL::temporarySignedRoute('account.email.confirm', now()->addMinutes(self::EXPIRE_MINUTES), [
            'user' => $user->id,
            'hash' => sha1($email),
        ]);
    }
}
