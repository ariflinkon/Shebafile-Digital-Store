<?php

namespace App\Models;

use App\Services\Integrations\WebhookDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** An outgoing webhook: POSTs signed JSON to a URL when something happens in the store. */
class Webhook extends Model
{
    public const EVENTS = [
        'order.created', 'order.paid', 'order.refunded', 'order.cancelled',
        'customer.created', 'subscriber.confirmed',
        'ticket.created', 'ticket.replied',
        'review.submitted',
        'affiliate.applied', 'gift_card.issued',
    ];

    /** After this many failed deliveries in a row the webhook is switched off. */
    public const MAX_FAILURES = 20;

    protected $fillable = ['name', 'url', 'events', 'secret', 'is_active', 'failures_in_row', 'last_delivered_at', 'last_status'];

    protected $hidden = ['secret'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['events' => 'array', 'secret' => 'encrypted', 'is_active' => 'boolean', 'last_delivered_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Webhook $webhook) => $webhook->secret ??= 'whsec_'.Str::random(32));
        static::saved(fn () => WebhookDispatcher::forget());
        static::deleted(fn () => WebhookDispatcher::forget());
    }

    public function listensTo(string $event): bool
    {
        return in_array('*', $this->events ?? [], true) || in_array($event, $this->events ?? [], true);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
    }

    /** Header value: "t=<unix>,v1=<hex hmac of "<unix>.<body>">" (same idea as Stripe, easy to check in n8n). */
    public function signature(string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);
    }
}
