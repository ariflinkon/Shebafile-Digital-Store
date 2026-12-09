<?php

namespace App\Filament\Resources\Campaigns;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Support\PlacedInNavigation;
use App\Marketing\CampaignSender;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Segment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** One-off sends to a segment: e-mail newsletter, SMS offer, WhatsApp broadcast. */
class CampaignResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('admin.marketing.campaigns.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.campaigns.plural');
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'sent' => 'success', 'sending' => 'info', 'scheduled' => 'warning', 'cancelled', 'failed' => 'danger', default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
            Radio::make('channel')->label(__('Channel'))->options(MessageTemplateResource::channelOptions())->inline()->required()->live()->default('email')
                ->afterStateUpdated(fn ($set) => $set('template_id', null)),
            Select::make('template_id')->label(__('admin.marketing.templates.label'))->required()->native(false)
                ->options(fn (Get $get) => MessageTemplate::query()->where('channel', $get('channel'))->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('segment_id')->label(__('admin.marketing.segments.label'))->native(false)->live()
                ->options(fn () => Segment::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder(__('Every customer who agreed')),
            TextInput::make('coupon_code')->label(__('Coupon for {coupon}'))->maxLength(40),
            TextInput::make('utm_campaign')->label('utm_campaign')->maxLength(80)->helperText(__('Empty = made from the name. Orders with this tag count as this campaign\'s sales.')),
            DateTimePicker::make('scheduled_at')->label(__('Send at'))->native(false)->seconds(false)
                ->helperText(__('Use "Schedule" or "Send now" in the list to start it.')),
            Text::make(fn (Get $get) => __(':count customers will receive it (agreed to :channel offers).', [
                'count' => number_format(app(CampaignSender::class)->audience(new Campaign([
                    'channel' => $get('channel') ?: 'email', 'segment_id' => $get('segment_id'),
                ]))->count()),
                'channel' => __('admin.marketing.channels.'.($get('channel') ?: 'email')),
            ]))->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => __('admin.marketing.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
            TextEntry::make('channel')->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
            TextEntry::make('started_at')->label(__('Started'))->dateTime('d M Y, h:i A')->placeholder('—'),
            TextEntry::make('finished_at')->label(__('Finished'))->dateTime('d M Y, h:i A')->placeholder('—'),
            ...collect(['recipients' => __('Recipients'), 'sent' => __('Sent'), 'failed' => __('Failed'), 'queued' => __('Waiting'),
                'opened' => __('Opened'), 'clicked' => __('Clicked'), 'orders' => __('Orders'), 'revenue' => __('Revenue')])
                ->map(fn ($label, $key) => TextEntry::make('stat_'.$key)->label($label)
                    ->state(function (Campaign $record) use ($key) {
                        $stats = once(fn () => $record->stats());

                        return $key === 'revenue' ? money($stats['revenue'], 'BDT', false) : number_format($stats[$key]);
                    }))
                ->values()->all(),
            TextEntry::make('utm_campaign')->label('utm_campaign')->columnSpan(2)->copyable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('segment'))
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->searchable()->weight('bold')
                    ->description(fn (Campaign $record) => $record->segment?->name ?? __('Every customer who agreed')),
                TextColumn::make('channel')->label(__('Channel'))->badge()->color('gray')->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.marketing.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('scheduled_at')->label(__('Send at'))->dateTime('d M Y, h:i A')->placeholder('—')->sortable(),
                TextColumn::make('recipients_count')->label(__('Recipients'))->numeric(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(Campaign::STATUSES)->mapWithKeys(fn ($s) => [$s => __('admin.marketing.statuses.'.$s)])->all()),
            ])
            ->recordActions([
                ViewAction::make()->label(__('Results')),
                Action::make('sendNow')->label(__('Send now'))->icon('heroicon-o-paper-airplane')->color('primary')
                    ->visible(fn (Campaign $record) => $record->isEditable() && static::canSend())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Campaign $record) => __(':count customers will receive it. This cannot be undone.', [
                        'count' => number_format(app(CampaignSender::class)->audience($record)->count()),
                    ]))
                    ->action(function (Campaign $record) {
                        $count = app(CampaignSender::class)->start($record);
                        Notification::make()->title(__(':count messages queued.', ['count' => number_format($count)]))->success()->send();
                    }),
                Action::make('schedule')->label(__('Schedule'))->icon('heroicon-o-clock')->color('gray')
                    ->visible(fn (Campaign $record) => $record->status === 'draft' && static::canSend())
                    ->schema([DateTimePicker::make('scheduled_at')->label(__('Send at'))->required()->native(false)->seconds(false)->minDate(now()->subMinute())])
                    ->fillForm(fn (Campaign $record) => ['scheduled_at' => $record->scheduled_at ?? now()->addHour()->startOfHour()])
                    ->action(fn (Campaign $record, array $data) => $record->update(['status' => 'scheduled', 'scheduled_at' => $data['scheduled_at']])),
                Action::make('cancel')->label(__('Cancel'))->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Campaign $record) => in_array($record->status, ['scheduled', 'sending'], true) && static::canSend())
                    ->requiresConfirmation()
                    ->action(fn (Campaign $record) => app(CampaignSender::class)->cancel($record)),
                EditAction::make()->visible(fn (Campaign $record) => $record->isEditable()),
                DeleteAction::make()->visible(fn (Campaign $record) => in_array($record->status, ['draft', 'cancelled'], true)),
            ])
            ->defaultSort('created_at', 'desc');
    }

    protected static function canSend(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.send');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCampaigns::route('/')];
    }
}
