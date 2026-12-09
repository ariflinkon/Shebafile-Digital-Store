<?php

namespace App\Filament\Resources\GiftCards;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\GiftCard;
use App\Services\GiftCards\GiftCardService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Gift cards: sold as products, or created here (prizes, apologies, corporate gifts). */
class GiftCardResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'gift_cards';

    protected static ?string $model = GiftCard::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static string|UnitEnum|null $navigationGroup = 'sales';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('admin.gift_cards.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.gift_cards.plural');
    }

    public static function canViewAny(): bool
    {
        return feature('gift_cards') && static::userCan('view');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // balance changes go through "Adjust balance" so they are logged
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('initial_value')->label(__('Value'))->required()->numeric()->minValue(1)->prefix('৳'),
            DateTimePicker::make('expires_at')->label(__('Valid until'))->native(false)
                ->default(fn () => ($days = (int) setting('gift_cards.valid_days', 365)) > 0 ? now()->addDays($days) : null),
            TextInput::make('recipient_email')->label(__('Send to (e-mail)'))->email(),
            TextInput::make('recipient_name')->label(__('Recipient name')),
            TextInput::make('sender_name')->label(__('From'))->default('ShebaFile'),
            Textarea::make('message')->label(__('Message'))->rows(2)->maxLength(500)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextEntry::make('code')->copyable(),
            TextEntry::make('balance')->label(__('Balance'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
            TextEntry::make('initial_value')->label(__('Value'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
            TextEntry::make('recipient_email')->label(__('Sent to'))->placeholder('—'),
            TextEntry::make('order.number')->label(__('Bought in order'))->placeholder('—'),
            TextEntry::make('expires_at')->label(__('Valid until'))->date('d M Y')->placeholder(__('admin.blocklist.never')),
            RepeatableEntry::make('transactions')->label(__('History'))->columnSpanFull()->columns(4)->schema([
                TextEntry::make('created_at')->hiddenLabel()->dateTime('d M Y, h:i A'),
                TextEntry::make('amount')->hiddenLabel()->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').money($state, 'BDT', false))
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success'),
                TextEntry::make('order.number')->hiddenLabel()->placeholder('—'),
                TextEntry::make('note')->hiddenLabel()->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('Code'))->searchable()->copyable()->fontFamily('mono'),
                TextColumn::make('initial_value')->label(__('Value'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
                TextColumn::make('balance')->label(__('Balance'))->formatStateUsing(fn ($state) => money($state, 'BDT', false))->weight('bold')->sortable(),
                TextColumn::make('recipient_email')->label(__('Sent to'))->searchable()->placeholder('—'),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->state(fn (GiftCard $record) => $record->problem() ?? 'active')
                    ->formatStateUsing(fn ($state) => __('admin.gift_cards.statuses.'.$state))
                    ->color(fn ($state) => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('expires_at')->label(__('Valid until'))->date('d M Y')->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label(__('admin.common.created'))->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['active' => __('admin.gift_cards.statuses.active'), 'disabled' => __('admin.gift_cards.statuses.disabled')]),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('send')->label(__('Send'))->icon('heroicon-o-envelope')->color('gray')
                    ->visible(fn (GiftCard $record) => $record->problem() === null && static::userCan('manage'))
                    ->schema([
                        TextInput::make('email')->label(__('E-mail'))->email()->required(),
                        TextInput::make('name')->label(__('Recipient name')),
                        Textarea::make('message')->label(__('Message'))->rows(2)->maxLength(500),
                    ])
                    ->fillForm(fn (GiftCard $record) => ['email' => $record->recipient_email, 'name' => $record->recipient_name, 'message' => $record->message])
                    ->action(function (GiftCard $record, array $data) {
                        app(GiftCardService::class)->send($record, $data['email'], $data['name'] ?? null, $data['message'] ?? null);
                        Notification::make()->title(__('affiliates.gift.sent', ['email' => $data['email']]))->success()->send();
                    }),
                Action::make('adjust')->label(__('Adjust balance'))->icon('heroicon-o-adjustments-horizontal')->color('gray')
                    ->visible(fn () => static::userCan('manage'))
                    ->schema([
                        TextInput::make('amount')->label(__('Add (or remove with a minus)'))->numeric()->required()->prefix('৳'),
                        TextInput::make('note')->label(__('Reason'))->required()->maxLength(190),
                    ])
                    ->action(fn (GiftCard $record, array $data) => app(GiftCardService::class)->adjust($record, (float) $data['amount'], $data['note'], auth('admin')->user())),
                Action::make('toggle')->label(fn (GiftCard $record) => $record->status === 'active' ? __('Disable') : __('Enable'))
                    ->icon(fn (GiftCard $record) => $record->status === 'active' ? 'heroicon-o-no-symbol' : 'heroicon-o-check')
                    ->color(fn (GiftCard $record) => $record->status === 'active' ? 'danger' : 'success')
                    ->visible(fn () => static::userCan('manage'))->requiresConfirmation()
                    ->action(fn (GiftCard $record) => $record->update(['status' => $record->status === 'active' ? 'disabled' : 'active'])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageGiftCards::route('/')];
    }
}
