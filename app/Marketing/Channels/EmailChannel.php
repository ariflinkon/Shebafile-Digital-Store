<?php

namespace App\Marketing\Channels;

use App\Mail\MarketingEmail;
use App\Marketing\Links;
use App\Models\MarketingMessage;
use App\Models\MessageTemplate;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;

/** Marketing e-mail with open pixel, click tracking, UTM tags and one-click unsubscribe. */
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

        Mail::to($message->recipient)->send(new MarketingEmail(
            subjectLine: $content['subject'] ?: t(setting('general.site_name')),
            bodyHtml: $html,
            openPixel: route('marketing.open', $message->token),
            unsubscribeUrl: $vars['unsubscribe_url'] ?? null,
        ));

        return ['ok' => true];
    }
}
