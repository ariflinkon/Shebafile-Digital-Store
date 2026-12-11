<?php

namespace App\Filament\Resources\HelpArticles;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\ContentFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Help center articles: how to download, pay with bKash through EPS, activate a license... */
class HelpArticleResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static ?string $model = HelpArticle::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('admin.content.help_articles.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.content.help_articles.plural');
    }

    protected static function categoryOptions(): array
    {
        return HelpCategory::query()->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => t($c->name)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make()->schema([
                    ContentFields::title(),
                    ContentFields::slug(),
                    ...ContentFields::richText('body', __('Article'), 'help'),
                ]),
            ]),
            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make(__('admin.products.publish'))->schema([
                    Select::make('help_category_id')->label(__('Category'))->native(false)->required()->options(fn () => static::categoryOptions())
                        ->createOptionForm([
                            TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')->requiredWithout('name.en'),
                            TextInput::make('name.en')->label(__('admin.common.name').' (English)'),
                        ])
                        ->createOptionUsing(fn (array $data) => HelpCategory::create($data)->id),
                    Select::make('status')->label(__('admin.common.status'))->native(false)->required()->default('published')
                        ->options(ContentFields::statusOptions(['draft', 'published'])),
                    Toggle::make('is_featured')->label(__('Show under "Popular articles"')),
                    TextInput::make('sort')->label(__('admin.common.sort'))->numeric()->default(0),
                ]),
                ContentFields::seo(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('category'))
            ->columns([
                TextColumn::make('title')->label(__('Title'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->weight('bold')->wrap()
                    ->description(fn (HelpArticle $record) => t($record->category?->name))->searchable(['title', 'slug']),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.content.statuses.'.$state))->color(fn ($state) => ContentFields::statusColor($state)),
                TextColumn::make('views')->label(__('Views'))->numeric()->sortable(),
                TextColumn::make('helpful')->label(__('Helpful'))
                    ->state(fn (HelpArticle $record) => $record->helpfulPercent() === null ? null : $record->helpfulPercent().'% ('.($record->helpful_yes + $record->helpful_no).')')
                    ->placeholder('—'),
                TextColumn::make('updated_at')->label(__('admin.common.updated'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('help_category_id')->label(__('Category'))->options(fn () => static::categoryOptions()),
                SelectFilter::make('status')->options(ContentFields::statusOptions(['draft', 'published'])),
            ])
            ->recordActions([
                Action::make('open')->label(__('View'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (HelpArticle $record) => $record->url(), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('views', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHelpArticles::route('/'),
            'create' => Pages\CreateHelpArticle::route('/create'),
            'edit' => Pages\EditHelpArticle::route('/{record}/edit'),
        ];
    }
}
