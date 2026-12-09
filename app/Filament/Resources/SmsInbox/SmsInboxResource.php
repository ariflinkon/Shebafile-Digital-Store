<?php

namespace App\Filament\Resources\SmsInbox;

use App\Filament\Support\PlacedInNavigation;
use App\Models\SmsInbox;
use App\Models\SmsOptout;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Replies to your SMS and WhatsApp messages. STOP / বন্ধ opts the number out of all marketing; START / চালু opts it in. */
class SmsInboxResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = SmsInbox::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 42;

    protected static ?string $slug = 'sms-inbox';

    public static function getNavigationLabel(): string
    {
        return __('SMS & WhatsApp replies');
    }

    public static function getPluralModelLabel(): string
    {
        return __('SMS & WhatsApp replies');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('device:id,name,channel'))
            ->columns([
                TextColumn::make('from')->label(__('From'))->searchable()->formatStateUsing(fn (string $state) => '+'.$state)
                    ->description(fn (SmsInbox $r) => $r->device ? $r->device->name.' · '.($r->device->channel === 'whatsapp' ? 'WhatsApp' : 'SMS') : null),
                TextColumn::make('body')->label(__('Message'))->searchable()->wrap()->limit(200),
                TextColumn::make('action')->label(__('Action'))->badge()->placeholder('—')
                    ->color(fn (?string $state) => $state === 'unsubscribed' ? 'danger' : 'success'),
                TextColumn::make('received_at')->label(__('Received'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('action')->options(['unsubscribed' => 'unsubscribed', 'resubscribed' => 'resubscribed'])])
            ->recordActions([
                Action::make('optOut')->label(__('Opt out'))->icon('heroicon-o-no-symbol')->color('gray')->requiresConfirmation()
                    ->visible(fn (SmsInbox $r) => (bool) auth('admin')->user()?->can('marketing.manage') && ! SmsOptout::query()->where('phone', $r->from)->exists())
                    ->action(fn (SmsInbox $r) => SmsOptout::query()->firstOrCreate(['phone' => $r->from], ['source' => 'admin'])),
            ])
            ->defaultSort('id', 'desc')
            ->poll('60s')
            ->emptyStateHeading(__('No replies yet'));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSmsInbox::route('/')];
    }
}
