<?php

namespace App\Filament\Resources\Tags;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Tag;
use App\Support\Slug;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TagResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'products';

    protected static string $createPermission = 'create';

    protected static string $updatePermission = 'update';

    protected static string $deletePermission = 'delete';

    protected static ?string $model = Tag::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('admin.tags.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.tags.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')->requiredWithout('name.en')->maxLength(80),
            TextInput::make('name.en')->label(__('admin.common.name').' (English)')->maxLength(80),
            TextInput::make('slug')->label(__('admin.common.slug'))->maxLength(120)
                ->dehydrateStateUsing(fn ($state) => filled($state) ? Slug::make($state) : null)
                ->unique(ignoreRecord: true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))
                    ->formatStateUsing(fn (Tag $record) => t($record->name))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('name', 'like', "%{$search}%")),
                TextColumn::make('slug')->label(__('admin.common.slug'))->color('gray'),
                TextColumn::make('products_count')->label(__('admin.products.plural'))->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()])
            ->defaultSort('products_count', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTags::route('/')];
    }
}
