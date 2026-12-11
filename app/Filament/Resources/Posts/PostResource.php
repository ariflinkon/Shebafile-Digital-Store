<?php

namespace App\Filament\Resources\Posts;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\ContentFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class PostResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'content';

    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static string|UnitEnum|null $navigationGroup = 'content';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('admin.content.posts.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.content.posts.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make()->schema([
                    ContentFields::title(),
                    ContentFields::slug(),
                    Grid::make(2)->schema([
                        Textarea::make('excerpt.bn')->label(__('Summary').' (বাংলা)')->rows(3)->maxLength(400),
                        Textarea::make('excerpt.en')->label(__('Summary').' (English)')->rows(3)->maxLength(400),
                    ]),
                    ...ContentFields::richText('body', __('Article'), 'blog'),
                ]),
            ]),
            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make(__('admin.products.publish'))->schema([
                    Select::make('status')->label(__('admin.common.status'))->native(false)->required()->default('draft')->live()
                        ->options(ContentFields::statusOptions(Post::STATUSES)),
                    DateTimePicker::make('published_at')->label(__('admin.products.published_at'))->native(false)->seconds(false)
                        ->visible(fn (Get $get) => $get('status') !== 'draft')->required(fn (Get $get) => $get('status') === 'scheduled'),
                    Select::make('post_category_id')->label(__('Category'))->native(false)
                        ->options(fn () => PostCategory::query()->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => t($c->name)])->all())
                        ->createOptionForm([
                            TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')->requiredWithout('name.en'),
                            TextInput::make('name.en')->label(__('admin.common.name').' (English)'),
                        ])
                        ->createOptionUsing(fn (array $data) => PostCategory::create($data)->id),
                    Select::make('author_id')->label(__('Author'))->native(false)->searchable()
                        ->options(fn () => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', collect(config('shebafile.roles'))->filter(fn ($r) => $r['staff'])->keys()))
                            ->orderBy('name')->pluck('name', 'id')->all()),
                    Toggle::make('is_featured')->label(__('Show at the top of the blog')),
                ]),
                Section::make(__('Cover image'))->schema([
                    FileUpload::make('cover_image')->hiddenLabel()->image()->imageEditor()->disk('uploads')->directory('blog')->maxSize(4096)
                        ->helperText(__('1200 × 630 works for the blog and for Facebook shares.')),
                ]),
                Section::make(__('Products in this article'))->schema([
                    Select::make('product_ids')->hiddenLabel()->multiple()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Product::query()->where(fn ($q) => $q->where('slug', 'like', "%$search%")->orWhere('name', 'like', "%$search%"))
                            ->limit(30)->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                        ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereIn('id', $values)->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                        ->helperText(__('Shown as cards at the end of the article.')),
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
                ImageColumn::make('cover_image')->label('')->disk('uploads')->imageHeight(40),
                TextColumn::make('title')->label(__('Title'))->getStateUsing(fn ($record, $column) => t(data_get($record, $column->getName())))->weight('bold')->wrap()
                    ->description(fn (Post $record) => t($record->category?->name))->searchable(['title', 'slug']),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.content.statuses.'.$state))->color(fn ($state) => ContentFields::statusColor($state)),
                TextColumn::make('published_at')->label(__('admin.products.published_at'))->dateTime('d M Y')->sortable()->placeholder('—'),
                TextColumn::make('views')->label(__('Views'))->numeric()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ContentFields::statusOptions(Post::STATUSES)),
                SelectFilter::make('post_category_id')->label(__('Category'))
                    ->options(fn () => PostCategory::query()->get()->mapWithKeys(fn ($c) => [$c->id => t($c->name)])->all()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('open')->label(__('View'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Post $record) => $record->url(), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPosts::route('/'),
            'create' => Pages\CreatePost::route('/create'),
            'edit' => Pages\EditPost::route('/{record}/edit'),
        ];
    }
}
