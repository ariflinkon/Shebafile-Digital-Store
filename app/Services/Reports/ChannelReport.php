<?php

namespace App\Services\Reports;

use App\Models\MarketingMessage;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Marketing results per channel (e-mail, SMS, WhatsApp) for a date range: sent, delivered, seen, clicked,
 * failed, the orders that came from the links, and who saw / clicked.
 *
 *  - E-mail: delivered = the mail server took it; seen = the tracking image loaded or a link was clicked.
 *  - SMS: delivered = the phone network's delivery report; seen is not knowable for SMS, so only clicks count.
 *  - WhatsApp: delivered = two grey ticks; seen = blue ticks (if the person has read receipts on).
 */
class ChannelReport
{
    public const CHANNELS = ['email', 'sms', 'whatsapp'];

    public function __construct(public Carbon $from, public Carbon $to, public ?string $channel = null) {}

    public static function make(Carbon $from, Carbon $to, ?string $channel = null): self
    {
        return new self($from->copy()->startOfDay(), $to->copy()->endOfDay(), in_array($channel, self::CHANNELS, true) ? $channel : null);
    }

    protected function messages(): Builder
    {
        return MarketingMessage::query()
            ->whereBetween('marketing_messages.created_at', [$this->from, $this->to])
            ->when($this->channel, fn (Builder $query) => $query->where('marketing_messages.channel', $this->channel));
    }

    public function totals(): array
    {
        $m = $this->messages()->toBase()->selectRaw("count(*) as total,
            sum(case when status = 'sent' then 1 else 0 end) as sent,
            sum(case when delivered_at is not null then 1 else 0 end) as delivered,
            sum(case when opened_at is not null then 1 else 0 end) as seen,
            sum(case when clicked_at is not null then 1 else 0 end) as clicked,
            coalesce(sum(clicks), 0) as clicks,
            sum(case when status = 'failed' then 1 else 0 end) as failed,
            sum(case when status = 'skipped' then 1 else 0 end) as skipped,
            sum(case when status = 'queued' then 1 else 0 end) as queued")->first();

        $sent = (int) $m->sent;
        $orders = $this->orders();
        $rate = fn (int $part, int $of) => $of > 0 ? round($part / $of * 100, 1) : null;

        return [
            'total' => (int) $m->total,
            'sent' => $sent,
            'delivered' => (int) $m->delivered,
            'seen' => (int) $m->seen,
            'clicked' => (int) $m->clicked,
            'clicks' => (int) $m->clicks,
            'failed' => (int) $m->failed,
            'skipped' => (int) $m->skipped,
            'queued' => (int) $m->queued,
            'delivery_rate' => $rate((int) $m->delivered, $sent),
            'seen_rate' => $rate((int) $m->seen, $sent),
            'click_rate' => $rate((int) $m->clicked, $sent),
            'orders' => (clone $orders)->count(),
            'revenue' => (float) (clone $orders)->sum('total'),
        ];
    }

    /** Paid orders whose visit came from a marketing link (utm_medium = channel). */
    protected function orders(): Builder
    {
        return Order::query()->paid()->whereBetween('created_at', [$this->from, $this->to])
            ->where('attribution->utm_source', setting('marketing.utm_source', 'shebafile'))
            ->when($this->channel,
                fn (Builder $query) => $query->where('attribution->utm_medium', $this->channel),
                fn (Builder $query) => $query->whereIn('attribution->utm_medium', self::CHANNELS));
    }

    /** One row per channel, for the "All channels" view. */
    public function byChannel(): array
    {
        return collect(self::CHANNELS)->mapWithKeys(fn ($c) => [$c => self::make($this->from, $this->to, $c)->totals()])->all();
    }

    /** Per day: sent, delivered, seen, clicked, failed. */
    public function daily(): array
    {
        $rows = $this->messages()->toBase()->selectRaw("date(created_at) as day,
            sum(case when status = 'sent' then 1 else 0 end) as sent,
            sum(case when delivered_at is not null then 1 else 0 end) as delivered,
            sum(case when opened_at is not null then 1 else 0 end) as seen,
            sum(case when clicked_at is not null then 1 else 0 end) as clicked,
            sum(case when status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('day')->orderBy('day')->get()->keyBy('day');

        $days = [];
        for ($d = $this->from->copy(); $d->lte($this->to); $d->addDay()) {
            $r = $rows->get($d->toDateString());
            $days[] = ['day' => $d->toDateString(), 'sent' => (int) ($r->sent ?? 0), 'delivered' => (int) ($r->delivered ?? 0),
                'seen' => (int) ($r->seen ?? 0), 'clicked' => (int) ($r->clicked ?? 0), 'failed' => (int) ($r->failed ?? 0)];
        }

        return $days;
    }

    /** Results per campaign and per automation. */
    public function sources(): array
    {
        return $this->messages()->toBase()
            ->leftJoin('campaigns', 'campaigns.id', '=', 'marketing_messages.campaign_id')
            ->leftJoin('automations', 'automations.id', '=', 'marketing_messages.automation_id')
            ->selectRaw("coalesce(campaigns.name, automations.name, 'Other') as name,
                case when marketing_messages.campaign_id is not null then 'campaign' when marketing_messages.automation_id is not null then 'automation' else 'other' end as kind,
                marketing_messages.channel as channel, count(*) as total,
                sum(case when marketing_messages.status = 'sent' then 1 else 0 end) as sent,
                sum(case when marketing_messages.delivered_at is not null then 1 else 0 end) as delivered,
                sum(case when marketing_messages.opened_at is not null then 1 else 0 end) as seen,
                sum(case when marketing_messages.clicked_at is not null then 1 else 0 end) as clicked,
                sum(case when marketing_messages.status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('marketing_messages.campaign_id', 'marketing_messages.automation_id', 'marketing_messages.channel', 'campaigns.name', 'automations.name')
            ->orderByDesc('total')->limit(50)->get()
            ->map(fn ($r) => (array) $r)->all();
    }

    /** Most common reasons for failed messages. */
    public function failures(): array
    {
        return $this->messages()->where('marketing_messages.status', 'failed')->toBase()
            ->selectRaw('coalesce(error, ?) as reason, count(*) as total', ['—'])
            ->groupBy('reason')->orderByDesc('total')->limit(10)->get()->map(fn ($r) => (array) $r)->all();
    }
}
