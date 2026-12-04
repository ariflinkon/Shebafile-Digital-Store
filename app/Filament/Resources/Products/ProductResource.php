<?php

namespace App\Filament\Resources\Products;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\BlockBuilder;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Support\Slug;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Products: content (Bangla + English), one-time pricing in BDT, delivery
 * (files / links, download limits, access period), media, SEO.
 */
class ProductResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static string $permissionGroup = 'products';

    protected static string $createPermission = 'create';

    protected static string $updatePermission = 'update';

    protected static string $deletePermission = 'delete';

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('admin.products.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.products.plural');
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? t($record->name) : static::getModelLabel();
    }

    public static function options(string $prefix, array $values): array
    {
        return collect($values)->mapWithKeys(fn ($v) => [$v => __("admin.products.{$prefix}.{$v}")])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Tabs::make()->persistTabInQueryString()->tabs([
                    Tab::make(__('admin.products.tab_content'))->icon('heroicon-o-document-text')->schema([
                        Grid::make(2)->schema([
                            TextInput::make('name.bn')->label(__('admin.common.name').' (বাংলা)')
                                ->requiredWithout('name.en')->maxLength(200),
                            TextInput::make('name.en')->label(__('admin.common.name').' (English)')->maxLength(200),
                        ]),
                        TextInput::make('slug')->label(__('admin.common.slug'))->maxLength(150)
                            ->helperText(__('admin.common.slug_hint'))
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Slug::make($state) : null)
                            ->unique(ignoreRecord: true),
                        RichEditor::make('short_description.bn')->label(__('admin.products.short_description').' (বাংলা)')
                            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                        RichEditor::make('short_description.en')->label(__('admin.products.short_description').' (English)')
                            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                        RichEditor::make('description.bn')->label(__('admin.common.description').' (বাংলা)')
                            ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('products/content'),
                        RichEditor::make('description.en')->label(__('admin.common.description').' (English)')
                            ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('products/content'),
                    ]),

                    Tab::make(__('admin.products.tab_delivery'))->icon('heroicon-o-arrow-down-tray')->schema([
                        Repeater::make('files')->label(__('admin.products.files'))
                            ->relationship('files')
                            ->defaultItems(0)
                            ->addActionLabel(__('admin.products.add_file'))
                            ->orderColumn('sort')
                            ->collapsible()
                            ->itemLabel(fn (array $state) => trim(($state['name'] ?? '').' '.($state['version'] ?? '')) ?: null)
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
                                TextInput::make('version')->label(__('admin.products.version'))->maxLength(30),
                                FileUpload::make('path')->label(__('admin.products.file'))
                                    ->disk('local')->directory('products')->visibility('private')
                                    ->preserveFilenames()->maxSize(2 * 1024 * 1024) // 2 GB (server limits apply)
                                    ->helperText(__('admin.products.file_hint')),
                                TextInput::make('external_url')->label(__('admin.products.external_url'))->url()->maxLength(2048)
                                    ->requiredWithout('path')->helperText(__('admin.products.external_url_hint')),
                                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
                            ])
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => [...$data, 'disk' => filled($data['path'] ?? null) ? 'local' : null])
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => [...$data, 'disk' => filled($data['path'] ?? null) ? 'local' : null]),
                        Grid::make(2)->schema([
                            Select::make('access_type')->label(__('admin.products.access_type'))->native(false)->live()
                                ->options(['lifetime' => __('admin.products.access.lifetime'), 'limited' => __('admin.products.access.limited')])
                                ->default('lifetime')->required(),
                            TextInput::make('access_days')->label(__('admin.products.access_days'))->numeric()->minValue(1)
                                ->visible(fn (Get $get) => $get('access_type') === 'limited')->required(fn (Get $get) => $get('access_type') === 'limited'),
                            TextInput::make('download_limit')->label(__('admin.products.download_limit'))->numeric()->minValue(1)
                                ->placeholder(__('admin.products.unlimited')),
                            TextInput::make('download_expiry_days')->label(__('admin.products.download_expiry_days'))->numeric()->minValue(1)
                                ->placeholder(__('admin.products.never')),
                        ]),
                        Grid::make(3)->schema([
                            Toggle::make('has_license')->label(__('admin.products.has_license'))->live()->inline(false)
                                ->helperText(__('admin.products.has_license_hint')),
                            TextInput::make('license_activation_limit')->label(__('admin.licenses.activation_limit'))->numeric()->minValue(1)
                                ->placeholder(__('admin.products.unlimited'))->visible(fn (Get $get) => (bool) $get('has_license')),
                            Toggle::make('certificate_enabled')->label(__('admin.courses.certificate_enabled'))->inline(false)
                                ->visible(fn (Get $get) => $get('type') === 'course')->default(true),
                            TextInput::make('license_validity_days')->label(__('admin.products.license_validity_days'))->numeric()->minValue(1)
                                ->placeholder(__('admin.delivery.lifetime'))->visible(fn (Get $get) => (bool) $get('has_license')),
                        ]),
                        Grid::make(2)->schema([
                            Textarea::make('purchase_note.bn')->label(__('admin.products.purchase_note').' (বাংলা)')->rows(3),
                            Textarea::make('purchase_note.en')->label(__('admin.products.purchase_note').' (English)')->rows(3),
                        ]),
                    ]),

                    Tab::make(__('admin.products.tab_media'))->icon('heroicon-o-photo')->schema([
                        FileUpload::make('thumbnail')->label(__('admin.products.thumbnail'))->image()->imageEditor()
                            ->disk('uploads')->directory('products')->maxSize(4096),
                        FileUpload::make('gallery')->label(__('admin.products.gallery'))->image()->multiple()->reorderable()
                            ->disk('uploads')->directory('products')->maxSize(4096)->maxFiles(12),
                        Grid::make(2)->schema([
                            TextInput::make('demo_video_url')->label(__('admin.products.demo_video_url'))->url(),
                            TextInput::make('live_preview_url')->label(__('admin.products.live_preview_url'))->url(),
                        ]),
                    ]),

                    Tab::make(__('admin.content.landing_tab'))->icon('heroicon-o-rectangle-group')->schema([
                        Text::make(__('admin.content.landing_hint')),
                        BlockBuilder::make('blocks', forProduct: true),
                    ]),

                    Tab::make('SEO')->icon('heroicon-o-magnifying-glass')->schema([
                        TextInput::make('seo.title')->label(__('admin.seo.title'))->maxLength(70),
                        Textarea::make('seo.description')->label(__('admin.seo.description'))->rows(2)->maxLength(170),
                        Toggle::make('seo.noindex')->label(__('admin.seo.noindex')),
                    ]),
                ]),
            ]),

            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make(__('admin.products.publish'))->schema([
                    Select::make('status')->label(__('admin.common.status'))->native(false)->live()
                        ->options(static::options('status', Product::STATUSES))->default('draft')->required(),
                    DateTimePicker::make('published_at')->label(__('admin.products.published_at'))->native(false)
                        ->visible(fn (Get $get) => in_array($get('status'), ['scheduled', 'published'], true))
                        ->required(fn (Get $get) => $get('status') === 'scheduled'),
                    Select::make('visibility')->label(__('admin.products.visibility_label'))->native(false)
                        ->options(static::options('visibility', Product::VISIBILITIES))->default('catalog_search')->required(),
                    Select::make('type')->label(__('admin.products.type_label'))->native(false)
                        ->options(static::options('type', Product::TYPES))->default('download')->required(),
                    Toggle::make('is_featured')->label(__('admin.products.is_featured')),
                ]),
                Section::make(__('admin.products.pricing'))->schema([
                    TextInput::make('regular_price')->label(__('admin.products.regular_price'))->numeric()->prefix('৳')
                        ->minValue(0)->required()->default(0),
                    TextInput::make('sale_price')->label(__('admin.products.sale_price'))->numeric()->prefix('৳')
                        ->minValue(0)->lt('regular_price'),
                    DateTimePicker::make('sale_starts_at')->label(__('admin.products.sale_starts_at'))->native(false),
                    DateTimePicker::make('sale_ends_at')->label(__('admin.products.sale_ends_at'))->native(false)->after('sale_starts_at'),
                    TextInput::make('usd_price')->label(__('admin.products.usd_price'))->numeric()->prefix('$')->minValue(0)
                        ->helperText(__('admin.products.usd_price_hint')),
                ]),
                Section::make(__('admin.products.organize'))->schema([
                    Select::make('categories')->label(__('admin.categories.plural'))->multiple()->native(false)
                        ->relationship('categories', 'slug')->preload()->searchable()
                        ->getOptionLabelFromRecordUsing(fn (Category $record) => $record->pathLabel()),
                    Select::make('tags')->label(__('admin.tags.plural'))->multiple()->searchable()
                        ->relationship('tags', 'slug')
                        ->getOptionLabelFromRecordUsing(fn (Tag $record) => t($record->name))
                        ->createOptionForm([TextInput::make('name.bn')->label(__('admin.common.name'))->required()])
                        ->createOptionUsing(fn (array $data) => Tag::create(['name' => ['bn' => $data['name']['bn']]])->getKey()),
                    TextInput::make('sku')->label('SKU')->maxLength(64)->unique(ignoreRecord: true),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('categories:id,name')->withCount('orderItems'))
            ->columns([
                ImageColumn::make('thumbnail')->label('')->disk('uploads')->square()->imageSize(44)
                    ->defaultImageUrl(asset('brand/shebafile-icon.webp')),
                TextColumn::make('name')->label(__('admin.common.name'))
                    ->formatStateUsing(fn (Product $record) => t($record->name))
                    ->description(fn (Product $record) => $record->categories->map(fn ($c) => t($c->name))->join(', '))
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))),
                TextColumn::make('regular_price')->label(__('admin.products.price'))->sortable()
                    ->formatStateUsing(fn (Product $record) => $record->isOnSale()
                        ? money($record->price(), 'BDT', false).' (‒'.$record->discountPercent().'%)'
                        : money($record->regular_price, 'BDT', false))
                    ->description(fn (Product $record) => $record->isOnSale() ? money($record->regular_price, 'BDT', false) : null),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("admin.products.status.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'published' => 'success', 'scheduled' => 'info', 'private' => 'warning', default => 'gray'
                    }),
                TextColumn::make('type')->label(__('admin.products.type_label'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => __("admin.products.type.{$state}"))->toggleable(),
                TextColumn::make('order_items_count')->label(__('admin.products.sales'))->sortable()->toggleable(),
                TextColumn::make('source')->label(__('admin.products.source'))->badge()->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label(__('admin.common.updated'))->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.common.status'))->options(static::options('status', Product::STATUSES)),
                SelectFilter::make('type')->label(__('admin.products.type_label'))->options(static::options('type', Product::TYPES)),
                SelectFilter::make('categories')->label(__('admin.categories.plural'))->relationship('categories', 'slug')
                    ->getOptionLabelFromRecordUsing(fn (Category $record) => t($record->name))->multiple()->preload(),
                TernaryFilter::make('is_featured')->label(__('admin.products.is_featured')),
                SelectFilter::make('source')->label(__('admin.products.source'))->options(['admin' => 'admin', 'import' => 'import']),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('duplicate')->label(__('admin.products.duplicate'))->icon('heroicon-o-document-duplicate')
                        ->authorize(fn () => static::canCreate())
                        ->action(function (Product $record) {
                            $copy = $record->replicate(['slug', 'sku', 'legacy_id', 'sales_count', 'rating_avg', 'rating_count', 'published_at']);
                            $copy->status = 'draft';
                            $copy->source = 'admin';
                            $copy->name = collect($record->name)->map(fn ($n) => $n ? $n.' (copy)' : $n)->all();
                            $copy->save();
                            $copy->categories()->sync($record->categories->pluck('id'));
                            $copy->tags()->sync($record->tags()->pluck('tags.id'));

                            return redirect(static::getUrl('edit', ['record' => $copy]));
                        }),
                    DeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')->label(__('admin.products.bulk_publish'))->icon('heroicon-o-eye')
                        ->authorize(fn () => static::userCan('update'))
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'published'])),
                    BulkAction::make('draft')->label(__('admin.products.bulk_draft'))->icon('heroicon-o-eye-slash')
                        ->authorize(fn () => static::userCan('update'))
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'draft'])),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->authorize(fn () => auth('admin')->user()?->isAdmin()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\SectionsRelationManager::class,
            RelationManagers\LessonsRelationManager::class,
            RelationManagers\StudentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
