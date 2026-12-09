<?php

namespace App\Filament\Resources\AffiliateCommissions;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Every commission: from a link, a coupon, added by hand, or a clawback after a refund. */
class AffiliateCommissionResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'affiliates';

    protected static ?string $model = AffiliateCommission::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 11;

    public static function getModelLabel(): string
    {
        return __('admin.affiliates.commission');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.affiliates.commissions');
    }

    public static function canViewAny(): bool
    {
        return feature('affiliates') && static::userCan('view');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'approved' => 'info', 'paid' => 'success', 'pending' => 'warning', default => 'danger',
        };
    }

    public static function affiliateOptions(): array
    {
        return Affiliate::query()->with('user:id,name')->get()->mapWithKeys(fn (Affiliate $a) => [$a->id => $a->user?->name.' ('.$a->code.')'])->all();
    }

    /** Manual commission (a sale the link missed, a bonus). Goes straight to "ready to pay". */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('affiliate_id')->label(__('admin.affiliates.label'))->required()->searchable()->options(fn () => static::affiliateOptions()),
            TextInput::make('amount')->label(__('Amount'))->required()->numeric()->prefix('৳'),
            TextInput::make('note')->label(__('Reason'))->required()->maxLength(190)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['affiliate.user:id,name', 'order:id,number']))
            ->columns([
                TextColumn::make('affiliate.user.name')->label(__('admin.affiliates.label'))->description(fn ($record) => $record->affiliate?->code),
                TextColumn::make('order.number')->label(__('Order'))->placeholder('—')->searchable(),
                TextColumn::make('source')->label(__('From'))->badge()->color('gray'),
                TextColumn::make('base_amount')->label(__('Sale'))->formatStateUsing(fn ($state) => money($state, 'BDT', false)),
                TextColumn::make('rate')->label('%'),
                TextColumn::make('amount')->label(__('Commission'))->formatStateUsing(fn ($state) => money($state, 'BDT', false))->weight('bold'),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('affiliates.commission_statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('created_at')->label(__('Date'))->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(AffiliateCommission::STATUSES)->mapWithKeys(fn ($s) => [$s => __('affiliates.commission_statuses.'.$s)])->all()),
                SelectFilter::make('affiliate_id')->label(__('admin.affiliates.label'))->options(fn () => static::affiliateOptions())->searchable(),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve now'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (AffiliateCommission $record) => $record->status === 'pending' && static::userCan('manage'))
                    ->action(fn (AffiliateCommission $record) => $record->update(['status' => 'approved', 'approved_at' => now()])),
                Action::make('reject')->label(__('Cancel'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (AffiliateCommission $record) => in_array($record->status, ['pending', 'approved'], true) && ! $record->payout_id && static::userCan('manage'))
                    ->requiresConfirmation()
                    ->action(fn (AffiliateCommission $record) => $record->update(['status' => 'rejected'])),
            ])
            ->toolbarActions([
                BulkAction::make('approve')->label(__('Approve now'))->icon('heroicon-o-check')
                    ->visible(fn () => static::userCan('manage'))->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $records->where('status', 'pending')->each->update(['status' => 'approved', 'approved_at' => now()])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAffiliateCommissions::route('/')];
    }
}
