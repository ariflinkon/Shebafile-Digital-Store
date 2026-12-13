<?php

namespace App\Filament\Resources\Menus;

use App\Filament\Support\PlacedInNavigation;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Support\TextSearch;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Header and footer menus: links to pages, categories, products, posts, store pages or any URL, with one level of sub-links. */
class MenuResource extends Resource
{
    use PlacedInNavigation;

    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bars-3';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('menu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Menus');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth('admin')->user()?->can('content.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny() && Menu::query()->count() < count(Menu::LOCATIONS);
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    /** One link; $depth 0 can have sub-links. */
    protected static function itemFields(int $depth = 0): array
    {
        $is = fn (string ...$types) => fn (Get $get) => in_array($get('type'), $types, true);
        $search = fn (string $model, string $column) => fn (string $search) => $model::query()
            ->where(fn ($q) => TextSearch::whereAnyContains($q, [$column], $search))->limit(20)->get()->mapWithKeys(fn ($r) => [$r->getKey() => t($r->{$column})])->all();
        $label = fn (string $model, string $column) => fn ($value) => t($model::query()->find($value)?->{$column});

        $fields = [
            Grid::make(['default' => 1, 'md' => 4])->schema([
                Select::make('display')->label(__('Opens'))->native(false)->default('links')->required()->live()
                    ->options(collect(Menu::DISPLAYS)->map(fn ($l) => __($l))->all())
                    ->visible(fn (Get $get) => $depth === 0 && $get('../../location') === 'main')
                    ->helperText(__('Automatic panels fill themselves from the catalog.'))->columnSpan(['md' => 2]),
                Select::make('type')->label(__('Link to'))->required()->live()->native(false)->default('page')
                    ->options(['page' => __('Page'), 'category' => __('Category'), 'product' => __('Product'), 'post' => __('Blog post'), 'route' => __('Store page'), 'url' => __('Custom URL'), 'none' => __('No link (heading only)')]),
                Select::make('target')->label(__('Page'))->visible($is('page'))->required($is('page'))->searchable()
                    ->getSearchResultsUsing($search(Page::class, 'title'))->getOptionLabelUsing($label(Page::class, 'title'))
                    ->options(fn () => Page::query()->latest('id')->limit(20)->get()->mapWithKeys(fn ($p) => [$p->id => t($p->title)])->all()),
                Select::make('target')->label(__('Category'))->visible($is('category'))->required($is('category'))->searchable()
                    ->options(fn () => Category::pathOptions()),
                Select::make('target')->label(__('Product'))->visible($is('product'))->required($is('product'))->searchable()
                    ->getSearchResultsUsing($search(Product::class, 'name'))->getOptionLabelUsing($label(Product::class, 'name')),
                Select::make('target')->label(__('Blog post'))->visible($is('post'))->required($is('post'))->searchable()
                    ->getSearchResultsUsing($search(Post::class, 'title'))->getOptionLabelUsing($label(Post::class, 'title')),
                Select::make('target')->label(__('Store page'))->visible($is('route'))->required($is('route'))->native(false)
                    ->options(collect(Menu::ROUTES)->map(fn ($l) => __($l))->all()),
                TextInput::make('url')->label(__('URL'))->visible($is('url'))->required($is('url'))->maxLength(500)->placeholder('https:// or /path')
                    ->rule(fn () => fn ($attribute, $value, $fail) => preg_match('~^(https?://|/|mailto:|tel:|#)~i', (string) $value) ? null : $fail(__('Start with https://, /, mailto: or tel:'))),
                TextInput::make('label.bn')->label(__('Text (বাংলা)'))->maxLength(80)->placeholder(__('Empty = name of the linked item')),
                TextInput::make('label.en')->label(__('Text (English)'))->maxLength(80),
                TextInput::make('badge.bn')->label(__('Badge (বাংলা)'))->maxLength(20)->placeholder(__('e.g. নতুন')),
                TextInput::make('badge.en')->label(__('Badge (English)'))->maxLength(20)->placeholder('New'),
                TextInput::make('icon')->label(__('Icon name'))->maxLength(40)->helperText(__('Optional, from the store icon set.')),
                Toggle::make('new_tab')->label(__('Open in a new tab'))->inline(false),
            ]),
        ];
        if ($depth < 2) {
            $fields[] = Repeater::make('children')->label($depth === 0 ? __('Sub-links (dropdown, or mega menu columns)') : __('Links in this column'))
                ->helperText($depth === 0 ? __('Give a sub-link its own links to turn the dropdown into a mega menu with columns.') : null)
                ->schema(static::itemFields($depth + 1))
                ->collapsible()->collapsed()->cloneable()->reorderableWithButtons()->defaultItems(0)->maxItems(20)
                ->itemLabel(fn (array $state) => static::itemLabel($state))->addActionLabel(__('Add sub-link'));
        }

        return $fields;
    }

    protected static function itemLabel(array $state): string
    {
        $text = t($state['label'] ?? null) ?: (Menu::ROUTES[$state['target'] ?? ''] ?? ($state['url'] ?? ''));

        return trim(($text ?: __('Link')).' · '.__(ucfirst($state['type'] ?? 'url')));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(3)->schema([
                Select::make('location')->label(__('Where'))->required()->native(false)->live()
                    ->options(collect(Menu::LOCATIONS)->map(fn ($l) => __($l))->all())
                    ->rule(fn (?Menu $record) => Rule::unique('menus', 'location')->ignore($record)),
                TextInput::make('title.bn')->label(__('Heading (বাংলা)'))->maxLength(60)->helperText(__('Footer columns show it above the links.')),
                TextInput::make('title.en')->label(__('Heading (English)'))->maxLength(60),
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
            ]),
            Repeater::make('items')->label(__('Links'))->schema(static::itemFields())->default([])
                ->collapsible()->cloneable()->reorderableWithButtons()->maxItems(30)
                ->itemLabel(fn (array $state) => static::itemLabel($state))->addActionLabel(__('Add link')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('location')->label(__('Where'))->formatStateUsing(fn (string $state) => __(Menu::LOCATIONS[$state] ?? $state))->weight('medium')
                    ->description(fn (Menu $record) => t($record->title)),
                TextColumn::make('items')->label(__('Links'))->state(fn (Menu $record) => count($record->items ?? [])),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
                TextColumn::make('updated_at')->label(__('Updated'))->since(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('location');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMenus::route('/'),
            'create' => Pages\CreateMenu::route('/create'),
            'edit' => Pages\EditMenu::route('/{record}/edit'),
        ];
    }
}
