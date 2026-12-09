<?php

namespace App\Services\Tracking;

/**
 * Extra pixels and scripts for one page: a product or a landing page can carry its own Meta / TikTok pixel
 * (e.g. a partner's ad account) and head / body code. Set by the controller, printed by the tracking partials.
 *
 * Stored as JSON: {fb_pixel_id, tiktok_pixel_id, head_html, body_html}.
 */
class PageScripts
{
    protected array $tracking = [];

    public function use(?array $tracking): void
    {
        $this->tracking = array_filter((array) $tracking, fn ($v) => filled($v));
    }

    public function fbPixel(): ?string
    {
        $id = preg_replace('/\D+/', '', (string) ($this->tracking['fb_pixel_id'] ?? ''));

        return $id !== '' && $id !== preg_replace('/\D+/', '', (string) setting('tracking.fb_pixel_id')) ? $id : null;
    }

    public function tiktokPixel(): ?string
    {
        $id = preg_replace('/[^A-Za-z0-9]+/', '', (string) ($this->tracking['tiktok_pixel_id'] ?? ''));

        return $id !== '' && $id !== setting('tracking.tiktok_pixel_id') ? $id : null;
    }

    public function head(): string
    {
        return (string) ($this->tracking['head_html'] ?? '');
    }

    public function body(): string
    {
        return (string) ($this->tracking['body_html'] ?? '');
    }
}
