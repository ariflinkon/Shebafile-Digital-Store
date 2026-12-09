<?php

namespace App\Filament\Resources\BlocklistEntries;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\BlocklistEntry;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Blocked e-mails, e-mail domains and IPs: checked at registration, login, social login and (later) checkout. */
class BlocklistEntryResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'settings';

    protected static ?string $model = BlocklistEntry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    protected static string|UnitEnum|null $navigationGroup = 'system';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('admin.blocklist.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.blocklist.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('type')->label(__('admin.blocklist.type'))->options(BlocklistEntry::TYPES)->required()->native(false)->live(),
                TextInput::make('value')->label(__('admin.blocklist.value'))->required()->maxLength(191)
                    ->rule(fn (Get $get) => match ($get('type')) {
                        'email' => 'email',
                        'ip' => 'ip',
                        'domain' => 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i',
                        default => 'string',
                    })
                    ->placeholder(fn (Get $get) => match ($get('type')) {
                        'email' => 'spam@example.com', 'domain' => 'mailinator.com', 'ip' => '203.0.113.7', default => null,
                    }),
                TextInput::make('reason')->label(__('admin.blocklist.reason'))->maxLength(191),
                DateTimePicker::make('expires_at')->label(__('admin.blocklist.expires_at'))->native(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')->label(__('admin.blocklist.type'))->badge()
                    ->formatStateUsing(fn (string $state) => BlocklistEntry::TYPES[$state] ?? $state),
                TextColumn::make('value')->label(__('admin.blocklist.value'))->searchable()->copyable(),
                TextColumn::make('reason')->label(__('admin.blocklist.reason'))->limit(40),
                TextColumn::make('expires_at')->label(__('admin.blocklist.expires_at'))->dateTime()
                    ->placeholder(__('admin.blocklist.never'))->sortable(),
                TextColumn::make('creator.name')->label(__('admin.activity.causer'))->toggleable(),
                TextColumn::make('created_at')->label(__('admin.common.created'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('type')->options(BlocklistEntry::TYPES)])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlocklistEntries::route('/'),
            'create' => Pages\CreateBlocklistEntry::route('/create'),
            'edit' => Pages\EditBlocklistEntry::route('/{record}/edit'),
        ];
    }
}
