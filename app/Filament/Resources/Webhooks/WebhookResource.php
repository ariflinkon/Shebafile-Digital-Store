<?php

namespace App\Filament\Resources\Webhooks;

use App\Filament\Support\PlacedInNavigation;
use App\Models\Webhook;
use App\Services\Integrations\WebhookDispatcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Outgoing webhooks for n8n, Zapier, Make or your own scripts: signed JSON POSTs when orders,
 * customers, tickets, reviews… change. Deliveries are queued, retried and kept for 30 days.
 */
class WebhookResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = Webhook::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 31;

    public static function getModelLabel(): string
    {
        return __('Webhook');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Webhooks');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('integrations.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(100)->placeholder('n8n: new orders to Google Sheets'),
                TextInput::make('url')->label(__('URL'))->required()->url()->maxLength(500)->placeholder('https://n8n.example.com/webhook/…')
                    ->rule(fn () => fn ($attribute, $value, $fail) => app()->isProduction() && ! str_starts_with((string) $value, 'https://') ? $fail(__('Use an https:// address.')) : null),
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true)
                    ->helperText(__('Switched off automatically after :n failed deliveries in a row.', ['n' => Webhook::MAX_FAILURES])),
            ]),
            Section::make(__('Events'))->schema([
                CheckboxList::make('events')->hiddenLabel()->required()->columns(3)->bulkToggleable()
                    ->options(['*' => __('Everything (all events)')] + collect(Webhook::EVENTS)->mapWithKeys(fn ($e) => [$e => $e])->all()),
            ]),
            Section::make(__('Signing secret'))->visibleOn('edit')
                ->description(__('Every request has the header X-ShebaFile-Signature: t=<time>,v1=<HMAC-SHA256 of "<time>.<body>" with this secret>.'))
                ->schema([
                    TextInput::make('secret')->hiddenLabel()->readOnly()->password()->revealable()->dehydrated(false)
                        ->formatStateUsing(fn (?Webhook $record) => $record?->secret),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->weight('medium')->description(fn (Webhook $record) => $record->url),
                TextColumn::make('events')->label(__('Events'))->badge()->color('gray')->limitList(3),
                TextColumn::make('last_status')->label(__('Last answer'))->badge()->placeholder('—')
                    ->color(fn (?int $state) => $state >= 200 && $state < 300 ? 'success' : 'danger')
                    ->description(fn (Webhook $record) => $record->last_delivered_at?->diffForHumans()),
                TextColumn::make('failures_in_row')->label(__('Failures in a row'))->numeric()->color(fn (int $state) => $state ? 'danger' : null),
                IconColumn::make('is_active')->label(__('admin.common.active'))->boolean(),
            ])
            ->recordActions([
                Action::make('test')->label(__('Send test'))->icon('heroicon-o-paper-airplane')->color('gray')
                    ->action(function (Webhook $record) {
                        $d = app(WebhookDispatcher::class)->test($record);
                        $d->status === 'delivered'
                            ? Notification::make()->title(__('Delivered (HTTP :status)', ['status' => $d->response_status]))->success()->send()
                            : Notification::make()->title(__('Not delivered'))->body($d->error)->danger()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [RelationManagers\DeliveriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWebhooks::route('/'),
            'create' => Pages\CreateWebhook::route('/create'),
            'edit' => Pages\EditWebhook::route('/{record}/edit'),
        ];
    }
}
