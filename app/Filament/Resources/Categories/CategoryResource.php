<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Category;
use App\Support\Slug;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategoryResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'products';

    protected static string $createPermission = 'create';

    protected static string $updatePermission = 'update';

    protected static string $deletePermission = 'delete';

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('admin.categories.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.categories.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')
                    ->requiredWithout('name.en')->maxLength(120),
                TextInput::make('name.en')->label(__('admin.common.name').' (English)')->maxLength(120),
                Select::make('parent_id')->label(__('admin.categories.parent'))->native(false)->searchable()
                    ->options(fn (?Category $record) => collect(Category::pathOptions())->except($record?->getKey())->all()),
                TextInput::make('slug')->label(__('admin.common.slug'))->maxLength(150)
                    ->helperText(__('admin.common.slug_hint'))
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Slug::make($state) : null)
                    ->unique(ignoreRecord: true),
                Textarea::make('description.bn')->label(__('admin.common.description').' (বাংলা)')->rows(3),
                Textarea::make('description.en')->label(__('admin.common.description').' (English)')->rows(3),
                FileUpload::make('image')->label(__('admin.common.image'))->image()->disk('uploads')->directory('categories')->imageEditor(),
                TextInput::make('icon')->label(__('admin.categories.icon'))->placeholder('heroicon-o-academic-cap'),
                TextInput::make('sort')->label(__('admin.common.sort'))->numeric()->default(0),
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
            ]),
            Section::make('SEO')->collapsed()->columns(2)->schema([
                TextInput::make('seo.title')->label(__('admin.seo.title'))->maxLength(70),
                Textarea::make('seo.description')->label(__('admin.seo.description'))->rows(2)->maxLength(170),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('products'))
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))
                    ->formatStateUsing(fn (Category $record) => t($record->name))
                    ->description(fn (Category $record) => $record->parent ? '↳ '.t($record->parent->name) : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('name', 'like', "%{$search}%")),
                TextColumn::make('slug')->label(__('admin.common.slug'))->color('gray')->toggleable(),
                TextColumn::make('products_count')->label(__('admin.products.plural'))->sortable(),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
            ])
            ->filters([
                SelectFilter::make('parent_id')->label(__('admin.categories.parent'))
                    ->options(fn () => Category::pathOptions()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
