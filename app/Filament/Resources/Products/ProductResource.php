<?php

namespace App\Filament\Resources\Products;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\BlockBuilder;
use App\Filament\Support\MediaPicker;
use App\Filament\Support\PageScriptFields;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Services\Delivery\GoogleDrive;
use App\Support\CheckoutLayout;
use App\Support\Slug;
use App\Support\TextSearch;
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
use Filament\Forms\Components\Radio;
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
use Filament\Schemas\Components\Utilities\Set;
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
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Products: content (Bangla + English), one-time pricing in BDT, delivery
 * (files / links, download limits, access period), media, SEO.
 */
class ProductResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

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

    /** @return array<string, string> */
    public static function relationTypeOptions(): array
    {
        return ['related' => __('Related'), 'frequently_bought' => __('Frequently bought together'), 'order_bump' => __('Order bump (checkout)'),
            'upsell' => __('Upsell (after purchase)'), 'cross_sell' => __('Cross-sell (after purchase)'), 'downsell' => __('Downsell')];
    }

    protected static function syncLinks(Product $record, array $state): void
    {
        $rows = [];
        foreach (array_values($state) as $i => $row) {
            $id = (int) ($row['related_product_id'] ?? 0);
            $type = $row['type'] ?? null;
            if (! $id || $id === $record->id || ! in_array($type, Product::RELATION_TYPES, true)) {
                continue;
            }
            $rows[$type.':'.$id] = ['product_id' => $record->id, 'related_product_id' => $id, 'type' => $type,
                'special_price' => filled($row['special_price'] ?? null) ? round((float) $row['special_price'], 2) : null,
                'offer_text' => array_filter((array) ($row['offer_text'] ?? []), 'filled') ? json_encode(array_filter($row['offer_text'], 'filled'), JSON_UNESCAPED_UNICODE) : null,
                'sort' => $i];
        }
        DB::transaction(function () use ($record, $rows) {
            DB::table('product_relations')->where('product_id', $record->id)->delete();
            if ($rows) {
                DB::table('product_relations')->insert(array_values($rows));
            }
        });
    }

    protected static function fileData(array $data): array
    {
        $changelog = array_filter(array_map(fn ($v) => filled($v) ? trim((string) $v) : null, (array) ($data['changelog'] ?? [])));

        return [...$data, 'changelog' => $changelog ?: null];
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
                            ->helperText(__('admin.products.slug_hint'))
                            ->live(onBlur: true)->afterStateUpdated(fn ($state, Set $set) => filled($state) && ! Slug::isAscii($state) ? $set('slug', Slug::ascii($state)) : null)
                            ->regex(Slug::ASCII_PATTERN)->validationMessages(['regex' => __('admin.products.slug_english')])
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Slug::ascii($state) : null)
                            ->unique(ignoreRecord: true)
                            ->rule(fn (?Product $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                                if (filled($value) && Slug::takenAtRoot(Slug::ascii($value), $record)) {
                                    $fail(__('This address is already used by a page, another product or the store. Choose another one.'));
                                }
                            }),
                        RichEditor::make('short_description.bn')->label(__('admin.products.short_description').' (বাংলা)')
                            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                        RichEditor::make('short_description.en')->label(__('admin.products.short_description').' (English)')
                            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                        Toggle::make('meta.description_is_html')->label(__('Write the description in custom HTML'))->live()
                            ->helperText(__('For fully designed descriptions: your own HTML and CSS (inline <style> works). Scripts are not run.')),
                        RichEditor::make('description.bn')->label(__('admin.common.description').' (বাংলা)')
                            ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('products/content')
                            ->visible(fn (Get $get) => ! $get('meta.description_is_html')),
                        RichEditor::make('description.en')->label(__('admin.common.description').' (English)')
                            ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('products/content')
                            ->visible(fn (Get $get) => ! $get('meta.description_is_html')),
                        Textarea::make('meta.description_html.bn')->label(__('Description HTML (বাংলা)'))->rows(16)->maxLength(200000)
                            ->extraInputAttributes(['style' => 'font-family:ui-monospace,monospace;font-size:13px'])
                            ->visible(fn (Get $get) => (bool) $get('meta.description_is_html')),
                        Textarea::make('meta.description_html.en')->label(__('Description HTML (English)'))->rows(16)->maxLength(200000)
                            ->extraInputAttributes(['style' => 'font-family:ui-monospace,monospace;font-size:13px'])
                            ->visible(fn (Get $get) => (bool) $get('meta.description_is_html'))
                            ->helperText(__('Empty = the Bangla HTML is shown to everyone.')),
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
                                // Everything is delivered from Google Drive (files, folders, course videos): no uploads here.
                                TextInput::make('external_url')->label(__('Google Drive link'))->url()->maxLength(2048)->required()
                                    ->helperText(__('A Drive file or folder link. Buyers open or download it from there.'))->live(onBlur: true),
                                Toggle::make('drive_private')->label(__('Private Google Drive link: only buyers\' e-mails can open it'))->columnSpanFull()
                                    ->visible(fn (Get $get) => str_contains((string) $get('external_url'), 'drive.google.com') || str_contains((string) $get('external_url'), 'docs.google.com'))
                                    ->helperText(fn () => app(GoogleDrive::class)->configured()
                                        ? __('Keep the Drive link "Restricted" and share it with :email as Editor. Each buyer\'s e-mail gets view access after payment; refunds remove it.', ['email' => app(GoogleDrive::class)->accountEmail()])
                                        : __('First add the Google service account in Products → Delivery settings.')),
                                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
                                Select::make('variant_id')->label(__('Only for tier'))->native(false)->placeholder(__('All tiers'))
                                    ->options(fn ($livewire) => ($p = static::formProduct($livewire)) ? $p->variants()->get()->mapWithKeys(fn ($v) => [$v->id => t($v->name)])->all() : [])
                                    ->visible(fn ($livewire) => (bool) static::formProduct($livewire)?->variants()->exists()),
                                DateTimePicker::make('released_at')->label(__('Released on'))->native(false)->seconds(false)
                                    ->helperText(__('Shown in the changelog on the product page.')),
                                Textarea::make('changelog.bn')->label(__('What changed (বাংলা)'))->rows(3)->helperText(__('One change per line.')),
                                Textarea::make('changelog.en')->label(__('What changed (English)'))->rows(3),
                            ])
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => static::fileData($data))
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => static::fileData($data)),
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
                        Grid::make(2)->schema([
                            Textarea::make('purchase_note.bn')->label(__('admin.products.purchase_note').' (বাংলা)')->rows(3),
                            Textarea::make('purchase_note.en')->label(__('admin.products.purchase_note').' (English)')->rows(3),
                        ]),
                    ]),

                    Tab::make(__('admin.products.tab_media'))->icon('heroicon-o-photo')->schema([
                        // Upload from the computer or pick from the media library (uploads are added to the library on save).
                        FileUpload::make('thumbnail')->label(__('admin.products.thumbnail'))->image()->imageEditor()
                            ->disk('uploads')->directory('products')->maxSize(4096)
                            ->hintAction(MediaPicker::action('thumbnail')),
                        FileUpload::make('gallery')->label(__('admin.products.gallery'))->image()->multiple()->reorderable()
                            ->disk('uploads')->directory('products')->maxSize(4096)->maxFiles(12)
                            ->hintAction(MediaPicker::action('gallery', multiple: true)),
                        Grid::make(2)->schema([
                            Radio::make('image_ratio')->label(__('Image shape'))->inline()->required()->default('10:7')
                                ->options(['10:7' => __('10:7 (Default)'), '4:3' => '4:3'])
                                ->helperText(__('How the product images are shown on cards and the product page. Upload images in the same shape (e.g. 1000 × 700 or 1000 × 750).')),
                            Select::make('show_sales_count')->label(__('Purchase count'))->native(false)->selectablePlaceholder(false)
                                ->options(['' => __('Default (store setting)'), '1' => __('Show'), '0' => __('Hide')])
                                ->formatStateUsing(fn ($state) => $state === null ? '' : ($state ? '1' : '0'))
                                ->dehydrateStateUsing(fn ($state) => $state === '' || $state === null ? null : (bool) (int) $state)
                                ->helperText(__('"Sold N times" for this product. Default follows Settings → Fonts & appearance.')),
                        ]),
                        FileUpload::make('sample_file')->label(__('Free sample (PDF or image)'))
                            ->helperText(__('A preview anyone can download from the product page, e.g. the first pages of an e-book.'))
                            ->disk('uploads')->directory('samples')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(20 * 1024)
                            ->hintAction(MediaPicker::action('sample_file', types: ['image', 'document'], extensions: ['pdf', 'jpg', 'jpeg', 'png', 'webp'])),
                        Grid::make(2)->schema([
                            TextInput::make('demo_video_url')->label(__('admin.products.demo_video_url'))->url(),
                            TextInput::make('live_preview_url')->label(__('admin.products.live_preview_url'))->url(),
                        ]),
                    ]),

                    Tab::make(__('Price tiers'))->icon('heroicon-o-square-3-stack-3d')->schema([
                        Text::make(__('Optional. Sell the same product at different prices, e.g. "Single site", "5 sites", "Lifetime + support". When tiers exist, buyers pick one and its price replaces the product price. Files can be limited to one tier in the Delivery tab.')),
                        Repeater::make('variants')->hiddenLabel()->relationship('variants')->orderColumn('sort')->defaultItems(0)
                            ->collapsible()->reorderableWithButtons()->columns(3)->addActionLabel(__('Add a tier'))
                            ->itemLabel(fn (array $state) => trim(($state['name']['bn'] ?? '') ?: ($state['name']['en'] ?? '')) ?: null)
                            ->schema([
                                TextInput::make('name.bn')->label(__('Name (বাংলা)'))->requiredWithout('name.en')->maxLength(80),
                                TextInput::make('name.en')->label(__('Name (English)'))->maxLength(80),
                                TextInput::make('sku')->label('SKU')->maxLength(64)->unique('product_variants', 'sku', ignoreRecord: true),
                                TextInput::make('regular_price')->label(__('admin.products.regular_price'))->numeric()->minValue(0)->prefix('৳')->required(),
                                TextInput::make('sale_price')->label(__('admin.products.sale_price'))->numeric()->minValue(0)->prefix('৳')->lt('regular_price'),
                                Toggle::make('is_default')->label(__('Selected by default'))->inline(false),
                                Toggle::make('is_active')->label(__('admin.common.active'))->default(true)->inline(false),
                            ]),
                    ]),

                    Tab::make(__('Linked products'))->icon('heroicon-o-link')->schema([
                        Grid::make(2)->schema([
                            Select::make('meta.checkout_layout')->label(__('Order form layout (computers)'))->native(false)
                                ->options(CheckoutLayout::options(false))->placeholder(__('Store default')),
                            Select::make('meta.checkout_layout_mobile')->label(__('Order form layout (phones)'))->native(false)
                                ->options(CheckoutLayout::options(false))->placeholder(__('Store default')),
                        ]),
                        Grid::make(2)->visible(fn (Get $get) => $get('type') === 'membership')->schema([
                            Text::make(fn () => feature('membership') ? __('A membership is a one-time-priced pass: buyers get every included product until the access period ends (Delivery tab). Products added later to the included categories are given to active members every night.')
                                : __('Membership is switched off in Settings → Features, so this pass cannot be bought.'))->columnSpanFull(),
                            Toggle::make('meta.membership_all')->label(__('Include every product in the store'))->live()->inline(false),
                            Select::make('meta.membership_categories')->label(__('Include these categories'))->multiple()->native(false)
                                ->options(fn () => Category::pathOptions())->visible(fn (Get $get) => ! $get('meta.membership_all')),
                        ]),
                        Select::make('bundleProducts')->label(__('Products in this bundle / pass'))->multiple()->searchable()
                            ->relationship('bundleProducts', 'slug', fn (Builder $query, ?Product $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                            ->getOptionLabelFromRecordUsing(fn (Product $record) => t($record->name))
                            ->visible(fn (Get $get) => $get('type') === 'bundle' || ($get('type') === 'membership' && ! $get('meta.membership_all')))
                            ->helperText(__('Buying it gives access to every product chosen here.')),
                        Repeater::make('product_links')->label(__('Related products and offers'))
                            ->helperText(__('Related: "You may also like". Frequently bought: "Bought together". Order bump: tick box at checkout. Upsell / cross-sell / downsell: offers after purchase. Special price applies to bumps and offers.'))
                            ->defaultItems(0)->collapsible()->reorderableWithButtons()->columns(3)->addActionLabel(__('Link a product'))
                            ->schema([
                                Select::make('type')->label(__('Type'))->required()->native(false)->options(static::relationTypeOptions()),
                                Select::make('related_product_id')->label(__('Product'))->required()->searchable()
                                    ->getSearchResultsUsing(fn (string $search) => Product::query()
                                        ->where(fn ($query) => TextSearch::whereAnyContains($query, ['slug', 'name', 'sku'], $search))
                                        ->limit(30)->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                                    ->getOptionLabelUsing(fn ($value) => t(Product::query()->find($value)?->name)),
                                TextInput::make('special_price')->label(__('Special price'))->numeric()->minValue(0)->prefix('৳')
                                    ->placeholder(__('Normal price')),
                                TextInput::make('offer_text.bn')->label(__('Offer line (বাংলা)'))->maxLength(160)->columnSpan(['md' => 1])
                                    ->placeholder('একসাথে কিনলে ১০০ টাকা ছাড়'),
                                TextInput::make('offer_text.en')->label(__('Offer line (English)'))->maxLength(160)
                                    ->placeholder('Save ৳100 when you buy together'),
                            ])
                            ->itemLabel(fn (array $state) => filled($state['type'] ?? null) ? (static::relationTypeOptions()[$state['type']] ?? null) : null)
                            ->loadStateFromRelationshipsUsing(function (Repeater $component, ?Product $record) {
                                $component->state($record ? $record->relatedProducts()->get()->map(fn (Product $p) => [
                                    'type' => $p->pivot->type, 'related_product_id' => $p->id, 'special_price' => $p->pivot->special_price,
                                    'offer_text' => json_decode((string) $p->pivot->offer_text, true) ?: [],
                                ])->values()->all() : []);
                            })
                            ->saveRelationshipsUsing(fn (Product $record, ?array $state) => static::syncLinks($record, $state ?? []))
                            ->dehydrated(false),
                    ]),

                    Tab::make(__('admin.content.landing_tab'))->icon('heroicon-o-rectangle-group')->schema([
                        Text::make(__('admin.content.landing_hint')),
                        BlockBuilder::make('blocks', forProduct: true),
                    ]),

                    Tab::make('SEO')->icon('heroicon-o-magnifying-glass')->schema([
                        TextInput::make('seo.title')->label(__('admin.seo.title'))->maxLength(70),
                        Textarea::make('seo.description')->label(__('admin.seo.description'))->rows(2)->maxLength(170),
                        Toggle::make('seo.noindex')->label(__('admin.seo.noindex')),
                        PageScriptFields::make(),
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
                    Select::make('type')->label(__('admin.products.type_label'))->native(false)->live()
                        ->options(fn (?Product $record) => array_filter(static::options('type', Product::TYPES),
                            fn ($key) => $key !== 'membership' || feature('membership') || $record?->type === 'membership', ARRAY_FILTER_USE_KEY))
                        ->default('download')->required(),
                    Toggle::make('is_featured')->label(__('admin.products.is_featured')),
                ]),
                Section::make(__('Coming soon and pre-order'))->collapsible()->collapsed(fn (?Product $record) => ! $record?->is_preorder && ! $record?->waitlist_enabled)->schema([
                    Toggle::make('is_preorder')->label(__('Pre-order (sell now, deliver on release)'))->live(),
                    DateTimePicker::make('available_at')->label(__('Release date'))->native(false)->seconds(false)
                        ->visible(fn (Get $get) => (bool) $get('is_preorder'))->required(fn (Get $get) => (bool) $get('is_preorder'))
                        ->helperText(__('Files unlock and buyers get the delivery e-mail on this date.')),
                    Toggle::make('waitlist_enabled')->label(__('"Notify me" waitlist'))
                        ->helperText(fn (?Product $record) => __('Shown while the product is scheduled or on pre-order. Waiting: :count', [
                            'count' => $record ? $record->waitlist()->whereNull('notified_at')->count() : 0,
                        ])),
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
                    ->getStateUsing(fn (Product $record) => t($record->name))
                    ->description(fn (Product $record) => $record->categories->map(fn ($c) => t($c->name))->join(', '))
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->where(fn (Builder $q) => TextSearch::whereAnyContains($q, ['name', 'sku'], $search))),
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
                Action::make('view')->label(__('View'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Product $record) => $record->url(), shouldOpenInNewTab: true)->hidden(fn (Product $record) => $record->trashed()),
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

    protected static function formProduct($livewire): ?Product
    {
        $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof Product ? $record : null;
    }
}
