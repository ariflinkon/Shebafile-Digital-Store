<?php

namespace App\Filament\Resources\SmsMessages\Widgets;

use App\Models\SmsMessage;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Last 30 days of SMS + WhatsApp: sent, delivered, seen, bought. One grouped query. */
class OutreachStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $r = SmsMessage::query()->where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw("
            count(*) as total,
            sum(case when sent_at is not null then 1 else 0 end) as sent,
            sum(case when delivered_at is not null then 1 else 0 end) as delivered,
            sum(case when read_at is not null then 1 else 0 end) as seen,
            sum(case when purchased_at is not null then 1 else 0 end) as bought,
            sum(case when status in ('queued', 'sending') then 1 else 0 end) as waiting,
            sum(case when status = 'failed' then 1 else 0 end) as failed")->first();
        $pct = fn ($n, $of) => $of ? round($n * 100 / $of).'%' : '—';

        return [
            Stat::make(__('Sent (30 days)'), number_format((int) $r->sent))->description(__(':n waiting · :f failed', ['n' => (int) $r->waiting, 'f' => (int) $r->failed])),
            Stat::make(__('Delivered'), $pct((int) $r->delivered, (int) $r->sent)),
            Stat::make(__('Seen (WhatsApp)'), number_format((int) $r->seen)),
            Stat::make(__('Bought within 7 days'), number_format((int) $r->bought))->color('success'),
        ];
    }
}
