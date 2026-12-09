<?php

namespace App\Filament\Resources\TrackingEvents;

use App\Filament\Support\PlacedInNavigation;
use App\Models\TrackingEvent;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Debug log of server-side pixel events and what each platform answered. */
class TrackingEventResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = TrackingEvent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('admin.tracking.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.tracking.plural');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('tracking.manage');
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

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('platform'),
            TextEntry::make('event'),
            TextEntry::make('event_id')->copyable(),
            TextEntry::make('status')->badge()->color(fn (string $state) => $state === 'sent' ? 'success' : 'danger')
                ->helperText(fn (TrackingEvent $record) => $record->http_status ? 'HTTP '.$record->http_status : null),
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('order.number')->label(__('admin.orders.label'))->placeholder('—'),
            TextEntry::make('payload')->columnSpanFull()->state(fn (TrackingEvent $record) => static::pretty($record->payload)),
            TextEntry::make('response')->columnSpanFull()->state(fn (TrackingEvent $record) => static::pretty($record->response)),
        ]);
    }

    protected static function pretty(?array $value): HtmlString
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new HtmlString('<pre style="white-space:pre-wrap;font-size:12px;margin:0">'.e($json).'</pre>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('admin.orders.date'))->dateTime('d M Y, h:i:s A')->sortable(),
                TextColumn::make('platform')->badge()->color('gray'),
                TextColumn::make('event')->searchable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'sent' ? 'success' : 'danger')
                    ->description(fn (TrackingEvent $record) => $record->http_status ? 'HTTP '.$record->http_status : null),
                TextColumn::make('event_id')->toggleable(isToggledHiddenByDefault: true)->searchable(),
            ])
            ->filters([
                SelectFilter::make('platform')->options(['facebook' => 'Facebook', 'google' => 'Google', 'tiktok' => 'TikTok']),
                SelectFilter::make('status')->options(['sent' => 'sent', 'failed' => 'failed']),
                SelectFilter::make('event')->options(fn () => TrackingEvent::query()->distinct()->orderBy('event')->pluck('event', 'event')->all()),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTrackingEvents::route('/'),
            'view' => Pages\ViewTrackingEvent::route('/{record}'),
        ];
    }
}
