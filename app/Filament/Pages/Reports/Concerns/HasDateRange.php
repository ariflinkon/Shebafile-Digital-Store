<?php

namespace App\Filament\Pages\Reports\Concerns;

use Carbon\Carbon;

/** From / To fields with quick presets, at most two years at once. */
trait HasDateRange
{
    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->from = today()->subDays(29)->toDateString();
        $this->to = today()->toDateString();
    }

    public function preset(string $preset): void
    {
        [$from, $to] = match ($preset) {
            'today' => [today(), today()],
            '7' => [today()->subDays(6), today()],
            'month' => [today()->startOfMonth(), today()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'year' => [today()->startOfYear(), today()],
            default => [today()->subDays(29), today()],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function range(): array
    {
        $from = rescue(fn () => Carbon::parse($this->from), today()->subDays(29), false);
        $to = rescue(fn () => Carbon::parse($this->to), today(), false);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 731) {
            $from = $to->copy()->subDays(731);
        }

        return [$from, $to];
    }
}
