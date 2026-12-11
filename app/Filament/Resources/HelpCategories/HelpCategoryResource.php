<?php

namespace App\Filament\Resources\HelpCategories;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\BlockBuilder;
use App\Filament\Support\ContentFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\HelpCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class HelpCategoryResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static ?string $model = HelpCategory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('admin.content.help_categories.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.content.help_categories.plural');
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
            Select::make('icon')->label(__('Icon'))->options(BlockBuilder::icons())->searchable(),
            TextInput::make('sort')->label(__('admin.common.sort'))->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('articles'))
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->weight('bold')
                    ->description(fn (HelpCategory $record) => $record->slug)->searchable(['name', 'slug']),
                TextColumn::make('articles_count')->label(__('Articles'))->numeric(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('sort');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageHelpCategories::route('/')];
    }
}
