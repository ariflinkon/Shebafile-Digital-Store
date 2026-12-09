<?php

namespace App\Filament\Resources\Licenses;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\License;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** License keys issued for software. Created automatically on payment; staff can also issue one by hand. */
class LicenseResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'licenses';

    protected static ?string $model = License::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'key';

    public static function getModelLabel(): string
    {
        return __('admin.licenses.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.licenses.plural');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['key', 'email'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(['lg' => 2])->columns(2)->schema([
                TextInput::make('key')->label(__('admin.licenses.key'))->required()->maxLength(64)
                    ->default(fn () => License::generateKey())->unique(ignoreRecord: true)
                    ->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create')
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                    ->extraInputAttributes(['class' => 'font-mono']),
                Select::make('product_id')->label(__('admin.orders.product'))->required()->searchable()
                    ->options(fn () => Product::query()->where('has_license', true)->orWhere('type', 'software')
                        ->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                    ->disabledOn('edit'),
                TextInput::make('email')->label(__('admin.common.email'))->email()->maxLength(190)
                    ->dehydrateStateUsing(fn (?string $state) => $state ? mb_strtolower(trim($state)) : null),
                Select::make('status')->label(__('admin.common.status'))->native(false)->required()->default('active')
                    ->options(['active' => __('admin.licenses.state.active'), 'revoked' => __('admin.licenses.state.revoked')]),
                Textarea::make('notes')->label(__('admin.orders.note'))->rows(3)->columnSpanFull(),
            ]),
            Section::make(__('admin.licenses.limits'))->columnSpan(['lg' => 1])->schema([
                TextInput::make('activation_limit')->label(__('admin.licenses.activation_limit'))->numeric()->minValue(1)
                    ->placeholder(__('admin.products.unlimited')),
                DateTimePicker::make('expires_at')->label(__('admin.licenses.expires_at'))->native(false)
                    ->placeholder(__('admin.delivery.lifetime')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product:id,name', 'order:id,number'])->withCount('activations'))
            ->columns([
                TextColumn::make('key')->label(__('admin.licenses.key'))->fontFamily('mono')->copyable()->searchable()
                    ->description(fn (License $record) => t($record->product?->name)),
                TextColumn::make('email')->label(__('admin.common.email'))->searchable()->placeholder('—'),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->getStateUsing(fn (License $record) => $record->state())
                    ->formatStateUsing(fn (string $state) => __("admin.licenses.state.{$state}"))
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'danger'),
                TextColumn::make('activations_count')->label(__('admin.licenses.activations'))->alignCenter()
                    ->formatStateUsing(fn ($state, License $record) => $state.' / '.($record->activation_limit ?? '∞')),
                TextColumn::make('expires_at')->label(__('admin.licenses.expires_at'))->dateTime('d M Y')
                    ->placeholder(__('admin.delivery.lifetime'))->sortable(),
                TextColumn::make('order.number')->label(__('admin.orders.label'))->placeholder('—')
                    ->url(fn (License $record) => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),
                TextColumn::make('created_at')->label(__('admin.orders.date'))->dateTime('d M Y')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.common.status'))
                    ->options(['active' => __('admin.licenses.state.active'), 'revoked' => __('admin.licenses.state.revoked')]),
                SelectFilter::make('product_id')->label(__('admin.orders.product'))->searchable()
                    ->options(fn () => Product::query()->whereHas('licenses')->get(['id', 'name'])
                        ->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all()),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ActivationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLicenses::route('/'),
            'create' => Pages\CreateLicense::route('/create'),
            'edit' => Pages\EditLicense::route('/{record}/edit'),
        ];
    }
}
