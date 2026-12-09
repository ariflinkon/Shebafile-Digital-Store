<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasDateRange;
use App\Filament\Support\PlacedInNavigation;
use App\Models\MarketingMessage;
use App\Services\Reports\ChannelReport;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** E-mail, SMS and WhatsApp results: sent, delivered, seen, clicked, failed, orders, and who saw each message. */
class ChannelReportsPage extends Page implements HasTable
{
    use HasDateRange;
    use InteractsWithTable;
    use PlacedInNavigation;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $slug = 'reports/messaging';

    protected string $view = 'filament.pages.channel-reports';

    /** '' = all channels */
    public string $channel = '';

    public static function canAccess(): bool
    {
        $user = auth('admin')->user();

        return (bool) ($user?->can('marketing.view') || $user?->can('marketing.manage') || $user?->can('reports.view'));
    }

    public static function getNavigationLabel(): string
    {
        return __('Message reports');
    }

    public function getTitle(): string
    {
        return __('Message reports: e-mail, SMS & WhatsApp');
    }

    public function pick(string $channel): void
    {
        $this->channel = in_array($channel, ChannelReport::CHANNELS, true) ? $channel : '';
        $this->resetTable();
    }

    public function report(): ChannelReport
    {
        return ChannelReport::make(...[...$this->range(), $this->channel ?: null]);
    }

    protected function getViewData(): array
    {
        $report = $this->report();

        return [
            'totals' => $report->totals(),
            'byChannel' => $this->channel ? [] : $report->byChannel(),
            'daily' => $report->daily(),
            'sources' => $report->sources(),
            'failures' => $report->failures(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Every message: who got it, who saw it, who clicked'))
            ->query(function (): Builder {
                [$from, $to] = $this->range();

                return MarketingMessage::query()->with('user:id,name')
                    ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                    ->when($this->channel, fn (Builder $query) => $query->where('channel', $this->channel));
            })
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime('j M, g:i a')->sortable(),
                TextColumn::make('channel')->label(__('Channel'))->badge()
                    ->formatStateUsing(fn ($state) => ['email' => __('E-mail'), 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'][$state] ?? $state)
                    ->color(fn ($state) => ['email' => 'info', 'sms' => 'warning', 'whatsapp' => 'success'][$state] ?? 'gray'),
                TextColumn::make('recipient')->label(__('To'))->searchable()
                    ->description(fn (MarketingMessage $record) => $record->user?->name),
                TextColumn::make('subject_line')->label(__('Message'))->limit(40)->placeholder('—')->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state, MarketingMessage $record) => $record->delivered_at && $state === 'sent' ? __('Delivered') : __(ucfirst($state)))
                    ->color(fn ($state, MarketingMessage $record) => match (true) {
                        $state === 'failed' => 'danger', $state === 'skipped' => 'gray', $state === 'queued' => 'warning',
                        (bool) $record->delivered_at => 'success', default => 'info',
                    })
                    ->tooltip(fn (MarketingMessage $record) => $record->error),
                IconColumn::make('seen')->label(__('Seen'))->boolean()->getStateUsing(fn (MarketingMessage $record) => (bool) $record->opened_at)
                    ->tooltip(fn (MarketingMessage $record) => $record->opened_at?->format('j M, g:i a')),
                TextColumn::make('clicks')->label(__('Clicks'))->numeric()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options([
                    'sent' => __('Sent'), 'failed' => __('Failed'), 'queued' => __('Waiting'), 'skipped' => __('Skipped'),
                ]),
                SelectFilter::make('engagement')->label(__('Engagement'))->options([
                    'delivered' => __('Delivered'), 'seen' => __('Seen'), 'clicked' => __('Clicked'), 'not_seen' => __('Not seen'),
                ])->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'delivered' => $query->whereNotNull('delivered_at'),
                    'seen' => $query->whereNotNull('opened_at'),
                    'clicked' => $query->whereNotNull('clicked_at'),
                    'not_seen' => $query->where('status', 'sent')->whereNull('opened_at'),
                    default => $query,
                }),
            ])
            ->defaultSort('id', 'desc')
            ->paginated([25, 50, 100]);
    }
}
