<?php

namespace App\Filament\Resources\Segments;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Category;
use App\Models\Product;
use App\Models\Segment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Customer groups built from purchase history, spend, activity, language and country. */
class SegmentResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = Segment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 5;

    protected const PRODUCT_RULES = ['bought_product', 'not_bought_product'];

    public static function getModelLabel(): string
    {
        return __('admin.marketing.segments.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.segments.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
            TextInput::make('description')->label(__('admin.common.description'))->maxLength(190),
            Radio::make('match')->label(__('Customers must match'))->inline()->default('all')->live()
                ->options(['all' => __('All rules'), 'any' => __('Any rule')])->columnSpanFull(),
            Repeater::make('rules')->label(__('Rules'))->columnSpanFull()->columns(2)->defaultItems(0)->live()
                ->addActionLabel(__('Add rule'))
                ->schema([
                    Select::make('type')->label(__('Rule'))->required()->live()->native(false)
                        ->options(collect(Segment::RULES)->mapWithKeys(fn ($r) => [$r => __('admin.marketing.rules.'.$r)])->all())
                        ->afterStateUpdated(fn ($set) => $set('value', null)),
                    Select::make('value')->label(__('Products'))->multiple()->searchable()->required()
                        ->options(fn () => Product::query()->orderByDesc('sales_count')->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                        ->visible(fn (Get $get) => in_array($get('type'), self::PRODUCT_RULES, true)),
                    Select::make('value')->label(__('admin.categories.plural'))->multiple()->searchable()->required()
                        ->options(fn () => Category::pathOptions())
                        ->visible(fn (Get $get) => $get('type') === 'bought_category'),
                    Select::make('value')->label(__('Language'))->required()->options(['bn' => 'বাংলা', 'en' => 'English'])
                        ->visible(fn (Get $get) => $get('type') === 'locale'),
                    TextInput::make('value')->label(__('Value'))->required()
                        ->numeric(fn (Get $get) => ! in_array($get('type'), ['country', 'source'], true))
                        ->visible(fn (Get $get) => filled($get('type')) && ! in_array($get('type'), [...self::PRODUCT_RULES, 'bought_category', 'locale', 'abandoned_cart'], true)),
                ]),
            Text::make(fn (?Segment $record, Get $get) => __(':count customers match right now.', [
                'count' => number_format((new Segment(['rules' => $get('rules'), 'match' => $get('match')]))->users()->count()),
            ]))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->searchable()->weight('bold')
                    ->description(fn (Segment $record) => $record->description),
                TextColumn::make('rules')->label(__('Rules'))
                    ->state(fn (Segment $record) => collect($record->rules)->map(fn ($r) => __('admin.marketing.rules.'.($r['type'] ?? '')))->join(', ') ?: __('Everyone')),
                TextColumn::make('members')->label(__('Customers'))->state(fn (Segment $record) => number_format($record->users()->count())),
            ])
            ->recordActions([
                Action::make('export')->label(__('Export CSV'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn () => (bool) auth('admin')->user()?->can('customers.export'))
                    ->action(fn (Segment $record) => static::export($record)),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('name');
    }

    /** Members with their consent, for use in other tools (personal data: handle with care). */
    public static function export(Segment $segment): StreamedResponse
    {
        activity('marketing')->performedOn($segment)->causedBy(auth('admin')->user())->log('segment exported');

        return response()->streamDownload(function () use ($segment) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'email', 'phone', 'email_consent', 'phone_consent', 'locale', 'country', 'created_at']);
            $segment->users()->select(['id', 'name', 'email', 'phone', 'email_marketing_consent', 'phone_marketing_consent', 'locale', 'country', 'created_at'])
                ->chunkById(1000, function ($users) use ($out) {
                    foreach ($users as $u) {
                        fputcsv($out, [$u->name, $u->email, $u->phone, (int) $u->email_marketing_consent, (int) $u->phone_marketing_consent,
                            $u->locale, $u->country, $u->created_at?->toDateString()]);
                    }
                }, 'users.id', 'id');
            fclose($out);
        }, 'segment-'.Str::slug($segment->name ?: 'export').'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSegments::route('/')];
    }
}
