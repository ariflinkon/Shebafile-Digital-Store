<?php

namespace App\Filament\Resources\Coupons;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Affiliate;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use UnitEnum;

class CouponResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'coupons';

    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('admin.coupons.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.coupons.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(['lg' => 2])->columns(2)->schema([
                TextInput::make('code')->label(__('admin.coupons.code'))->required()->maxLength(40)
                    ->regex('/^[A-Za-z0-9_\-]+$/')->unique(ignoreRecord: true)
                    ->default(fn () => strtoupper(Str::random(8)))
                    ->formatStateUsing(fn (?string $state) => $state ? strtoupper($state) : $state)
                    ->dehydrateStateUsing(fn (?string $state) => strtolower(trim((string) $state))),
                TextInput::make('description')->label(__('admin.coupons.description'))->maxLength(190),
                Radio::make('type')->label(__('admin.coupons.type'))->inline()->live()->required()->default('percent')
                    ->options(['percent' => __('admin.coupons.percent'), 'fixed' => __('admin.coupons.fixed')]),
                TextInput::make('amount')->label(__('admin.coupons.amount'))->numeric()->required()->minValue(0.01)
                    ->suffix(fn (Get $get) => $get('type') === 'fixed' ? '৳' : '%')
                    ->maxValue(fn (Get $get) => $get('type') === 'fixed' ? null : 100),
                TextInput::make('max_discount')->label(__('admin.coupons.max_discount'))->numeric()->prefix('৳')
                    ->visible(fn (Get $get) => $get('type') !== 'fixed'),
                TextInput::make('min_subtotal')->label(__('admin.coupons.min_subtotal'))->numeric()->prefix('৳'),
                Select::make('product_ids')->label(__('admin.coupons.products'))->multiple()->searchable()
                    ->options(fn () => Product::query()->orderByDesc('sales_count')->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                    ->helperText(__('admin.coupons.products_hint')),
                Select::make('category_ids')->label(__('admin.categories.plural'))->multiple()->searchable()
                    ->options(fn () => Category::pathOptions()),
                Toggle::make('exclude_sale_items')->label(__('admin.coupons.exclude_sale_items')),
                Toggle::make('first_order_only')->label(__('admin.coupons.first_order_only')),
                Select::make('affiliate_id')->label(__('Affiliate (gets the commission)'))->searchable()->native(false)
                    ->visible(fn () => feature('affiliates'))
                    ->options(fn () => Affiliate::query()->with('user:id,name')->where('status', 'active')->get()
                        ->mapWithKeys(fn (Affiliate $a) => [$a->id => $a->user?->name.' ('.$a->code.')'])->all())
                    ->helperText(__('Influencer code: every sale with this coupon credits this affiliate.')),
            ]),
            Section::make(__('admin.coupons.limits'))->columnSpan(['lg' => 1])->schema([
                Toggle::make('is_active')->label(__('admin.common.active'))->default(true),
                Toggle::make('auto_apply')->label(__('Automatic offer (no code needed)'))
                    ->helperText(__('Taken off in the cart by itself when the cart meets the rules above. If several fit, the biggest discount wins; a code the customer types replaces it.')),
                DateTimePicker::make('starts_at')->label(__('admin.coupons.starts_at'))->native(false),
                DateTimePicker::make('ends_at')->label(__('admin.coupons.ends_at'))->native(false)->after('starts_at'),
                TextInput::make('usage_limit')->label(__('admin.coupons.usage_limit'))->numeric()->minValue(1)
                    ->placeholder(__('admin.products.unlimited')),
                TextInput::make('usage_limit_per_customer')->label(__('admin.coupons.usage_limit_per_customer'))->numeric()->minValue(1)
                    ->placeholder(__('admin.products.unlimited')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('admin.coupons.code'))->weight('bold')->searchable()->copyable()
                    ->formatStateUsing(fn (string $state) => strtoupper($state))
                    ->description(fn (Coupon $record) => $record->description),
                TextColumn::make('amount')->label(__('admin.coupons.amount'))
                    ->formatStateUsing(fn (Coupon $record) => $record->type === 'fixed'
                        ? money($record->amount, 'BDT', false)
                        : rtrim(rtrim((string) $record->amount, '0'), '.').'%'),
                TextColumn::make('used_count')->label(__('admin.coupons.used'))->sortable()
                    ->formatStateUsing(fn (Coupon $record) => $record->used_count.($record->usage_limit ? ' / '.$record->usage_limit : '')),
                TextColumn::make('ends_at')->label(__('admin.coupons.ends_at'))->dateTime('d M Y')->placeholder('—')->sortable(),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
                IconColumn::make('auto_apply')->label(__('Automatic'))->boolean()->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('admin.common.active')),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCoupons::route('/'),
            'create' => Pages\CreateCoupon::route('/create'),
            'edit' => Pages\EditCoupon::route('/{record}/edit'),
        ];
    }
}
