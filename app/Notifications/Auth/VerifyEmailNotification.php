<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/** E-mail verification link, in the customer's language. */
class VerifyEmailNotification extends VerifyEmail
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.verify.subject', ['site' => t(setting('general.site_name'))]))
            ->greeting(__('account.mail.greeting'))
            ->line(__('account.verify.line'))
            ->action(__('account.verify.action'), $url)
            ->line(__('account.verify.ignore'));
    }
}
