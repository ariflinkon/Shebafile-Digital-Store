<?php

namespace App\Filament\Resources\SmsOptouts;

use App\Filament\Support\PlacedInNavigation;
use App\Models\SmsOptout;
use App\Services\Outreach\SmsGateway;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Numbers that get no marketing SMS or WhatsApp (they replied STOP, or were added here). */
class SmsOptoutResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = SmsOptout::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 43;

    protected static ?string $slug = 'sms-optouts';

    public static function getNavigationLabel(): string
    {
        return __('SMS & WhatsApp opt-outs');
    }

    public static function getModelLabel(): string
    {
        return __('opt-out');
    }

    public static function getPluralModelLabel(): string
    {
        return __('SMS & WhatsApp opt-outs');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('marketing.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('phone')->label(__('Phone number'))->required()->tel()
                ->dehydrateStateUsing(fn ($state) => SmsGateway::normalize($state))
                ->rule(fn () => fn ($attribute, $value, $fail) => SmsGateway::normalize($value) ? null : $fail(__('Not a valid phone number.')))
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, $state) => $rule->where('phone', SmsGateway::normalize($state))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('phone')->label(__('Phone number'))->searchable()->formatStateUsing(fn (string $state) => '+'.$state),
                TextColumn::make('source')->label(__('How'))->badge()->color('gray'),
                TextColumn::make('created_at')->label(__('Since'))->since()->sortable(),
            ])
            ->recordActions([DeleteAction::make()->label(__('Allow again'))])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSmsOptouts::route('/')];
    }
}
