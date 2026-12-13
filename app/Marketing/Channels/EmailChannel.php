<?php

namespace App\Marketing\Channels;

use App\Mail\MarketingEmail;
use App\Marketing\Links;
use App\Models\EmailLog;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use App\Services\Mail\MailSetup;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Marketing e-mail with open pixel, click tracking, UTM tags and one-click unsubscribe (through the marketing mail driver). */
class EmailChannel implements Channel
{
    public function available(): bool
    {
        return true;
    }

    public function send(MarketingMessage $message, MessageTemplate $template, array $content, array $vars): array
    {
        $html = (string) Markdown::parse($content['body']);
        $html = Links::trackClicks($html, $message);

        $subject = $content['subject'] ?: t(setting('general.site_name'));
        try {
            Mail::mailer(MailSetup::marketingMailer())->to($message->recipient)->send(new MarketingEmail(
                subjectLine: $subject,
                bodyHtml: $html,
                openPixel: route('marketing.open', $message->token),
                unsubscribeUrl: $vars['unsubscribe_url'] ?? null,
            ));
        } catch (Throwable $e) {
            // Failures show in Admin → E-mail log with the mail server's / provider's own message.
            EmailLog::record((string) $message->recipient, $subject, MarketingEmail::class, 'failed', $e->getMessage());

            throw $e;
        }

        return ['ok' => true];
    }
}
