<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Roles & permissions. Built-in roles (Admin, Manager, Support, Content Editor,
 * Accountant, Customer) come from config/shebafile.php; admins can tune their
 * permissions here and add new roles.
 */
class RoleResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'roles';

    protected static string $viewPermission = 'manage';

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'people';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('admin.roles.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.roles.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (config('shebafile.permissions') as $group => $actions) {
            $sections[] = CheckboxList::make('permission_groups.'.$group)
                ->label(Str::headline($group))
                ->options(collect($actions)->mapWithKeys(fn ($a) => ["{$group}.{$a}" => Str::headline($a)])->all())
                ->bulkToggleable()
                ->columns(3);
        }

        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label(__('admin.roles.name'))->required()->maxLength(60)
                    ->regex('/^[a-z0-9][a-z0-9\-]*$/')
                    ->unique(ignoreRecord: true)
                    ->helperText(__('admin.roles.name_hint'))
                    ->disabled(fn (?Role $record) => $record && array_key_exists($record->name, config('shebafile.roles'))),
            ]),
            Section::make(__('admin.roles.permissions'))
                ->hidden(fn (?Role $record) => $record?->name === 'admin')
                ->schema($sections),
            Section::make()->visible(fn (?Role $record) => $record?->name === 'admin')
                ->schema([Text::make(__('admin.roles.admin_note'))]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.roles.label'))
                    ->formatStateUsing(fn (string $state) => t(config("shebafile.roles.{$state}.label")) ?: $state)
                    ->description(fn (Role $record) => $record->name)
                    ->searchable(),
                IconColumn::make('built_in')->label(__('admin.roles.built_in'))->boolean()
                    ->getStateUsing(fn (Role $record) => array_key_exists($record->name, config('shebafile.roles'))),
                TextColumn::make('permissions_count')->counts('permissions')->label(__('admin.roles.permissions')),
                TextColumn::make('users_count')->counts('users')->label(__('admin.roles.users_count')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Role $record) => array_key_exists($record->name, config('shebafile.roles'))),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan('manage') && ! array_key_exists($record->name, config('shebafile.roles'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
