<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Password reset link, in the customer's language. */
class ResetPasswordNotification extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('account.reset.subject', ['site' => t(setting('general.site_name'))]))
            ->greeting(__('account.mail.greeting'))
            ->line(__('account.reset.line'))
            ->action(__('account.reset.action'), $url)
            ->line(__('account.reset.expire', ['count' => $expire]))
            ->line(__('account.reset.ignore'));
    }

    protected function resetUrl($notifiable): string
    {
        return url(route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()], false));
    }
}
