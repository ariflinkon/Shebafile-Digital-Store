<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A marketing e-mail, already rendered in the branded layout (App\Marketing\MarketingEmailHtml). */
class MarketingEmail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public ?string $unsubscribeUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function headers(): Headers
    {
        return new Headers(text: array_filter([
            // Gmail / Yahoo one-click unsubscribe (required for bulk senders).
            'List-Unsubscribe' => $this->unsubscribeUrl ? '<'.$this->unsubscribeUrl.'>' : null,
            'List-Unsubscribe-Post' => $this->unsubscribeUrl ? 'List-Unsubscribe=One-Click' : null,
        ]));
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->bodyHtml);
    }
}
