<?php

namespace App\Filament\Resources\MarketingMessages;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\MarketingMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Every marketing message: who, which channel, sent / failed / skipped, opened, clicked. */
class MarketingMessageResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = MarketingMessage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 7;

    public static function getModelLabel(): string
    {
        return __('admin.marketing.messages.label');
    }

    public static function getNavigationLabel(): string
    {
        return __('Sent messages (all channels)');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.messages.plural');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['campaign:id,name', 'automation:id,name']))
            ->columns([
                TextColumn::make('created_at')->label(__('admin.orders.date'))->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('recipient')->label(__('To'))->searchable()
                    ->description(fn (MarketingMessage $record) => $record->subject_line),
                TextColumn::make('channel')->label(__('Channel'))->badge()->color('gray')->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
                TextColumn::make('source')->label(__('From'))
                    ->state(fn (MarketingMessage $record) => $record->campaign?->name ?? $record->automation?->name),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.marketing.statuses.'.$state))
                    ->color(fn ($state) => CampaignResource::statusColor($state === 'skipped' ? 'draft' : $state))
                    ->description(fn (MarketingMessage $record) => $record->error ? str($record->error)->limit(60) : null),
                IconColumn::make('opened_at')->label(__('Opened'))->boolean()->state(fn (MarketingMessage $record) => $record->opened_at !== null),
                TextColumn::make('clicks')->label(__('Clicks'))->numeric(),
            ])
            ->filters([
                SelectFilter::make('channel')->options(MessageTemplateResource::channelOptions()),
                SelectFilter::make('status')->options(collect(['queued', 'sent', 'failed', 'skipped'])->mapWithKeys(fn ($s) => [$s => __('admin.marketing.statuses.'.$s)])->all()),
                SelectFilter::make('campaign_id')->label(__('admin.marketing.campaigns.label'))->relationship('campaign', 'name'),
                SelectFilter::make('automation_id')->label(__('admin.marketing.automations.label'))->relationship('automation', 'name'),
                TernaryFilter::make('clicked_at')->label(__('Clicked'))->nullable(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMarketingMessages::route('/')];
    }
}
