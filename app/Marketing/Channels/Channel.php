<?php

namespace App\Marketing\Channels;

use App\Models\MarketingMessage;
use App\Models\MessageTemplate;

interface Channel
{
    /** Configured and switched on. */
    public function available(): bool;

    /**
     * @param  array{subject: ?string, body: string}  $content  rendered template
     * @return array{ok: bool, provider_id?: ?string, error?: ?string}
     */
    public function send(MarketingMessage $message, MessageTemplate $template, array $content, array $vars): array;
}
