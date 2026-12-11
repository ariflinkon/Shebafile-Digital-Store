<?php

namespace App\Filament\Resources\PostCategories;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\ContentFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\PostCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PostCategoryResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static ?string $model = PostCategory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('admin.content.post_categories.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.content.post_categories.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            ContentFields::title('name', __('admin.common.name')),
            ContentFields::slug(),
            Grid::make(2)->schema([
                Textarea::make('description.bn')->label(__('admin.common.description').' (বাংলা)')->rows(2)->maxLength(300),
                Textarea::make('description.en')->label(__('admin.common.description').' (English)')->rows(2)->maxLength(300),
            ]),
            TextInput::make('sort')->label(__('admin.common.sort'))->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('posts'))
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->weight('bold')
                    ->description(fn (PostCategory $record) => $record->slug)->searchable(['name', 'slug']),
                TextColumn::make('posts_count')->label(__('Articles'))->numeric(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('sort');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePostCategories::route('/')];
    }
}
