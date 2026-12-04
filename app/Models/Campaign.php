<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Campaign extends Model
{
    public const STATUSES = ['draft', 'scheduled', 'sending', 'sent', 'cancelled'];

    protected $fillable = ['name', 'channel', 'template_id', 'segment_id', 'status', 'scheduled_at', 'started_at', 'finished_at',
        'utm_campaign', 'coupon_code', 'recipients_count', 'created_by'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Campaign $campaign) {
            if (blank($campaign->utm_campaign)) {
                $campaign->utm_campaign = Str::limit(Str::slug($campaign->name) ?: 'campaign', 60, '').'-'.now()->format('ymd');
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MarketingMessage::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }

    /** Sent / failed / opened / clicked counts and orders from the campaign's UTM tag. */
    public function stats(): array
    {
        $m = $this->messages()->toBase()
            ->selectRaw("sum(case when status = 'sent' then 1 else 0 end) as sent, sum(case when status = 'failed' then 1 else 0 end) as failed,
                sum(case when status = 'queued' then 1 else 0 end) as queued, sum(case when opened_at is not null then 1 else 0 end) as opened,
                sum(case when clicked_at is not null then 1 else 0 end) as clicked")->first();
        $orders = Order::query()->paid()->where('attribution->utm_campaign', $this->utm_campaign);

        return [
            'recipients' => $this->recipients_count,
            'sent' => (int) $m->sent,
            'failed' => (int) $m->failed,
            'queued' => (int) $m->queued,
            'opened' => (int) $m->opened,
            'clicked' => (int) $m->clicked,
            'orders' => (clone $orders)->count(),
            'revenue' => (float) (clone $orders)->sum('total'),
        ];
    }
}
