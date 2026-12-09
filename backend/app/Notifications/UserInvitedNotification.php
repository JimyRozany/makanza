<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email for an account created by staff (7.2-B): a link to the website's reset-password page with a
 * password-broker token. Setting the password there activates the `pending` account (DATABASE §4.8).
 */
class UserInvitedNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject(__('Your MAKANZA account is ready'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('An account was created for you on MAKANZA. Choose a password to start using it.'))
            ->action(__('Set your password'), $url)
            ->line(__('This link expires in :count minutes. After that, use "Forgot password?" on the sign-in page to get a new one.', ['count' => $minutes]));
    }
}
