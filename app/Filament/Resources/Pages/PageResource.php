<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\BlockBuilder;
use App\Filament\Support\ContentFields;
use App\Filament\Support\PageScriptFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Page;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Route;
use UnitEnum;

/** About, policies, landing pages: built from sections, served at /{slug}. */
class PageResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('admin.content.pages.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.content.pages.plural');
    }

    /** First URL segments that belong to the app (shop, cart, blog, admin...). A page there would never show. */
    public static function reservedSlugs(): array
    {
        return once(fn () => collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => strtok($route->uri(), '/'))
            ->filter(fn ($segment) => $segment && ! str_starts_with($segment, '{'))
            ->push(config('shebafile.admin_path'), 'storage', 'uploads', 'build', 'livewire')
            ->unique()->values()->all());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make()->schema([
                    ContentFields::title(),
                    ContentFields::slug(fn () => function (string $attribute, $value, \Closure $fail) {
                        if (filled($value) && in_array(mb_strtolower($value), static::reservedSlugs(), true)) {
                            $fail(__('This address is used by the store. Choose another one.'));
                        } elseif (filled($value) && Product::withTrashed()->where('slug', mb_strtolower($value))->exists()) {
                            $fail(__('A product already uses this address. Choose another one.'));
                        }
                    }),
                ]),
                Section::make(__('Sections'))->schema([BlockBuilder::make()]),
                PageScriptFields::make(),
            ]),
            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make(__('admin.products.publish'))->schema([
                    Select::make('status')->label(__('admin.common.status'))->native(false)->required()->default('draft')
                        ->options(ContentFields::statusOptions(['draft', 'published'])),
                    Select::make('template')->label(__('Layout'))->native(false)->required()->default('default')
                        ->options(collect(Page::TEMPLATES)->mapWithKeys(fn ($t) => [$t => __('admin.content.templates.'.$t)])->all()),
                    Select::make('placement')->label(__('Link in'))->native(false)->placeholder(__('Nowhere (link it yourself)'))
                        ->options(collect(Page::PLACEMENTS)->mapWithKeys(fn ($p) => [$p => __('admin.content.placements.'.$p)])->all()),
                    TextInput::make('sort')->label(__('admin.common.sort'))->numeric()->default(0),
                ]),
                ContentFields::seo(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('Title'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->weight('bold')
                    ->description(fn (Page $record) => '/'.$record->slug)->searchable(['title', 'slug']),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.content.statuses.'.$state))->color(fn ($state) => ContentFields::statusColor($state)),
                TextColumn::make('template')->label(__('Layout'))->formatStateUsing(fn ($state) => __('admin.content.templates.'.$state))->toggleable(),
                TextColumn::make('placement')->label(__('Link in'))->formatStateUsing(fn ($state) => __('admin.content.placements.'.$state))->placeholder('—'),
                TextColumn::make('updated_at')->label(__('admin.common.updated'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ContentFields::statusOptions(['draft', 'published'])),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('open')->label(__('View'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Page $record) => $record->url(), shouldOpenInNewTab: true)->visible(fn (Page $record) => $record->status === 'published'),
                EditAction::make(),
                ReplicateAction::make()->excludeAttributes(['slug', 'published_at'])
                    ->beforeReplicaSaved(fn (Page $replica) => $replica->forceFill(['status' => 'draft'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->defaultSort('sort');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPages::route('/'),
            'create' => Pages\CreatePage::route('/create'),
            'edit' => Pages\EditPage::route('/{record}/edit'),
        ];
    }
}
