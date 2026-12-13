<?php

namespace App\Filament\Resources\Tools;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Category;
use App\Models\Tool;
use App\Models\ToolPlan;
use App\Services\Tools\ToolBundle;
use App\Support\Slug;
use App\Support\Storefront;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use UnitEnum;

/** Tools on /tools: free or paid (one-time unlock + 1/3/6-month plans), built in or added as HTML/JS/CSS bundles. */
class ToolResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'products';

    protected static ?string $model = Tool::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = 'catalog';

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getModelLabel(): string
    {
        return __('Tool');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tools');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Tool ? $record->title() : parent::getRecordTitle($record);
    }

    /** Built-in tool views that exist in the code (resources/views/tools/builtin). */
    public static function builtinSlugs(): array
    {
        return collect(File::files(resource_path('views/tools/builtin')))
            ->map(fn ($f) => str_replace('.blade.php', '', $f->getFilename()))->sort()->values()->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(['lg' => 2])->columns(2)->schema([
                TextInput::make('name.bn')->label(__('Name (বাংলা)'))->requiredWithout('name.en')->maxLength(150),
                TextInput::make('name.en')->label(__('Name (English)'))->maxLength(150)
                    ->live(onBlur: true)->afterStateUpdated(fn ($state, Get $get, Set $set, string $operation) => $operation === 'create' && blank($get('slug')) && filled($state) ? $set('slug', Slug::ascii($state)) : null),
                Radio::make('source')->label(__('Source'))->inline()->live()->required()->default('bundle')
                    ->options(['bundle' => __('Custom code (HTML, CSS, JS)'), 'builtin' => __('Built-in tool')])
                    ->disabledOn('edit')->columnSpanFull(),
                Select::make('slug')->label(__('Built-in tool'))->required()->native(false)
                    ->options(fn (?Tool $record) => collect(static::builtinSlugs())
                        ->reject(fn ($s) => $s !== $record?->slug && Tool::query()->where('slug', $s)->exists())->mapWithKeys(fn ($s) => [$s => $s])->all())
                    ->visible(fn (Get $get) => $get('source') === 'builtin')->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create'),
                TextInput::make('slug')->label(__('URL slug'))->required()->maxLength(100)
                    ->prefix('/tools/')->regex(Slug::ASCII_PATTERN)->validationMessages(['regex' => __('admin.products.slug_english')])
                    ->dehydrateStateUsing(fn ($state) => Slug::ascii((string) $state))->unique(ignoreRecord: true)
                    ->visible(fn (Get $get) => $get('source') !== 'builtin'),
                Select::make('icon')->label(__('Icon'))->native(false)->searchable()->default('calc')->allowHtml()
                    ->options(fn () => static::iconOptions())
                    ->helperText(__('Used when no icon file is uploaded.')),
                FileUpload::make('custom_icon')->label(__('Custom icon (SVG, PNG or WebP)'))
                    ->disk('uploads')->directory('tools/icons')->maxSize(512)
                    ->acceptedFileTypes(['image/svg+xml', 'image/png', 'image/webp'])
                    ->helperText(__('Optional. Replaces the built-in icon on cards and menus. Square, at least 64 × 64.')),
                TextInput::make('sort_order')->label(__('Order'))->numeric()->default(0),
                Textarea::make('summary.bn')->label(__('Short text (বাংলা)'))->rows(2)->maxLength(300),
                Textarea::make('summary.en')->label(__('Short text (English)'))->rows(2)->maxLength(300),
                Textarea::make('description.bn')->label(__('Description under the tool (বাংলা)'))->rows(4),
                Textarea::make('description.en')->label(__('Description under the tool (English)'))->rows(4),
            ]),
            Section::make(__('Access and price'))->columnSpan(['lg' => 1])->schema([
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
                Toggle::make('is_featured')->label(__('Show in the footer'))->helperText(__('Featured tools appear under "Tools" in the footer.')),
                Toggle::make('requires_login')->label(__('Sign-in needed'))->default(true)->helperText(__('Visitors must sign in (free account) to use the tool.')),
                Radio::make('type')->label(__('Type'))->live()->required()->default('free')
                    ->options(['free' => __('Free'), 'paid' => __('Paid: summary free, details locked')]),
                TextInput::make('unlock_price')->label(__('One-time unlock price'))->numeric()->minValue(0)->prefix('৳')
                    ->helperText(__('Empty = no one-time unlock.'))->visible(fn (Get $get) => $get('type') === 'paid'),
                TextInput::make('unlock_hours')->label(__('One-time unlock lasts (hours)'))->numeric()->minValue(0)->default(24)
                    ->helperText(__('0 = for good.'))->visible(fn (Get $get) => $get('type') === 'paid'),
                Section::make(__('Export Payment (PDF / Excel / Word)'))->compact()->schema([
                    Toggle::make('export_fee_enabled')->label(__('Require payment on export only'))->live()
                        ->helperText(__('The tool stays free to use; downloading the result as a file needs a payment. Paid unlocks and plans include exports.')),
                    TextInput::make('export_price')->label(__('Export fee'))->numeric()->minValue(1)->prefix('৳')
                        ->required(fn (Get $get) => (bool) $get('export_fee_enabled'))->visible(fn (Get $get) => (bool) $get('export_fee_enabled')),
                    CheckboxList::make('export_formats')->label(__('Formats that need the fee'))->options(Tool::EXPORT_FORMATS)->columns(3)
                        ->default(array_keys(Tool::EXPORT_FORMATS))
                        ->required(fn (Get $get) => (bool) $get('export_fee_enabled'))->visible(fn (Get $get) => (bool) $get('export_fee_enabled')),
                    TextInput::make('export_hours')->label(__('Exports stay open for (hours)'))->numeric()->minValue(0)->default(24)
                        ->helperText(__('0 = for good.'))->visible(fn (Get $get) => (bool) $get('export_fee_enabled')),
                ]),
                Repeater::make('plans')->label(__('Plans (paid once, no auto-renewal)'))->relationship('plans')->defaultItems(0)
                    ->addActionLabel(__('Add a plan'))->maxItems(3)->columns(3)->visible(fn (Get $get) => $get('type') === 'paid')
                    ->schema([
                        Select::make('months')->label(__('Months'))->required()->native(false)->distinct()
                            ->options(collect(ToolPlan::MONTHS)->mapWithKeys(fn ($m) => [$m => $m])->all()),
                        TextInput::make('price')->label(__('Price'))->numeric()->minValue(1)->gt(0)->prefix('৳')->required(),
                        Toggle::make('is_active')->label(__('admin.common.active'))->default(true)->inline(false),
                    ]),
            ]),
            Section::make(__('Tool code'))->columnSpanFull()->columns(2)
                ->description(__('HTML for the tool, and for paid tools the HTML of the details (only sent to buyers). Write {{assets}} for the folder of images in an imported bundle. No PHP.'))
                ->visible(fn (Get $get) => $get('source') !== 'builtin')
                ->schema([
                    Textarea::make('code.markup')->label('HTML')->rows(14)->required(fn (Get $get) => $get('source') !== 'builtin')->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false']),
                    Textarea::make('code.premium')->label(__('Details HTML (paid)'))->rows(14)->visible(fn (Get $get) => $get('type') === 'paid')->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false']),
                    Textarea::make('code.script')->label('JavaScript')->rows(10)->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false'])
                        ->helperText(__('window.ShebaTool has slug, locale, unlocked and signedIn.')),
                    Textarea::make('code.style')->label('CSS')->rows(10)->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false']),
                ]),
            Section::make(__('Suggest to buyers'))->columnSpanFull()->collapsible()
                ->description(__('Customers who bought from these categories see this tool first on their dashboard.'))
                ->schema([
                    Select::make('category_ids')->hiddenLabel()->multiple()->native(false)->searchable()
                        ->options(fn () => Category::pathOptions()),
                ]),
            Section::make(__('Settings'))->columnSpanFull()->collapsible()
                ->description(__('Values the tool reads (rates, defaults). Empty uses the built-in default.'))
                ->schema([
                    KeyValue::make('config')->hiddenLabel()->keyLabel(__('Key'))->valueLabel(__('Value'))
                        ->helperText(fn (?Tool $record) => $record && ($defaults = config('shebafile.tool_defaults.'.$record->slug))
                            ? __('Defaults').': '.collect($defaults)->map(fn ($v, $k) => "$k=$v")->implode(', ') : null),
                ]),
        ]);
    }

    /** Icon picker options with a preview of each icon (sprite in public/store/icons.svg). */
    public static function iconOptions(): array
    {
        $sprite = e(asset('store/icons.svg'));

        return collect(Storefront::ICONS)->mapWithKeys(fn (string $icon) => [$icon => '<span style="display:inline-flex;align-items:center;gap:8px">'
            .'<svg width="18" height="18" style="fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round"><use href="'.$sprite.'#i-'.e($icon).'"/></svg>'
            .e($icon).'</span>'])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('slug')->label(__('Tool'))->formatStateUsing(fn (Tool $record) => $record->title())->weight('bold')
                    ->description(fn (Tool $record) => '/tools/'.$record->slug)->searchable(['slug', 'name']),
                ImageColumn::make('custom_icon')->label('')->disk('uploads')->imageSize(28)->toggleable(),
                TextColumn::make('type')->label(__('Type'))->badge()->color(fn (string $state) => $state === 'paid' ? 'primary' : 'gray')
                    ->formatStateUsing(fn (string $state, Tool $record) => ($state === 'paid' ? __('Paid') : __('Free')).($record->hasExportFee() ? ' + '.__('export fee') : '')),
                TextColumn::make('source')->label(__('Source'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === 'builtin' ? __('Built-in') : __('Custom code'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')->label(__('Price'))->state(fn (Tool $record) => $record->isPaid()
                    ? collect([(float) $record->unlock_price > 0 ? money($record->unlock_price, 'BDT', false).' ('.__('unlock').')' : null])
                        ->merge($record->plans->map(fn (ToolPlan $p) => money($p->price, 'BDT', false).' / '.$p->months.'m'))->filter()->implode(' · ')
                    : '—'),
                TextColumn::make('active_subscriptions_count')->label(__('Active plans'))->counts(['subscriptions as active_subscriptions_count' => fn ($q) => $q->current()])->sortable(),
                TextColumn::make('unlocks_count')->label(__('Unlocks'))->counts('unlocks')->sortable(),
                ToggleColumn::make('is_featured')->label(__('Footer')),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(['free' => __('Free'), 'paid' => __('Paid')]),
                SelectFilter::make('source')->label(__('Source'))->options(['builtin' => __('Built-in'), 'bundle' => __('Custom code')]),
            ])
            ->recordActions([
                Action::make('view')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Tool $record) => route('tools.show', $record), shouldOpenInNewTab: true),
                Action::make('export')->label(__('Download bundle'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (Tool $record) => $record->source === 'bundle')
                    ->action(fn (Tool $record) => response()->download(app(ToolBundle::class)->export($record), $record->slug.'.zip')->deleteFileAfterSend()),
                EditAction::make(),
                DeleteAction::make()->visible(fn (Tool $record) => $record->source === 'bundle')
                    ->after(fn (Tool $record) => File::deleteDirectory(ToolBundle::assetsDir($record->slug))),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->modifyQueryUsing(fn ($query) => $query->with('plans'));
    }

    public static function getRelations(): array
    {
        return [RelationManagers\SubscriptionsRelationManager::class, RelationManagers\UnlocksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTools::route('/'),
            'create' => Pages\CreateTool::route('/create'),
            'edit' => Pages\EditTool::route('/{record}/edit'),
        ];
    }
}
