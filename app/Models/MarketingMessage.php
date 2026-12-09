<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/** One message to one person (campaign or automation), with delivery and open/click status. */
class MarketingMessage extends Model
{
    protected $fillable = ['campaign_id', 'automation_id', 'user_id', 'subject_type', 'subject_id', 'channel', 'recipient', 'subject_line',
        'status', 'provider_id', 'error', 'token', 'sent_at', 'delivered_at', 'opened_at', 'clicked_at', 'clicks', 'links'];

    protected $attributes = ['status' => 'queued', 'clicks' => 0];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'delivered_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'links' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (MarketingMessage $message) {
            $message->token ??= Str::random(32);
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
