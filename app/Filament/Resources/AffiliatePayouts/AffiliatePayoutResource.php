<?php

namespace App\Filament\Resources\AffiliatePayouts;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Services\Affiliates\AffiliateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** Paying affiliates: requests from their dashboard, or started here; marked paid with the bKash/bank reference. */
class AffiliatePayoutResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'affiliates';

    protected static string $managePermission = 'payouts';

    protected static ?string $model = AffiliatePayout::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 12;

    public static function getModelLabel(): string
    {
        return __('admin.affiliates.payout');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.affiliates.payouts');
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

    public static function getNavigationBadge(): ?string
    {
        // Counted at most once a minute: the menu is drawn on every admin page.
        $open = Cache::remember('nav.badge.affiliatepayout', 60, fn () => AffiliatePayout::query()->where('status', 'requested')->count());

        return $open ? (string) $open : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('affiliate_id')->label(__('admin.affiliates.label'))->required()->searchable()->live()
                ->options(fn () => Affiliate::query()->with('user:id,name')->get()
                    ->filter(fn (Affiliate $a) => $a->balance() > 0)
                    ->mapWithKeys(fn (Affiliate $a) => [$a->id => $a->user?->name.' ('.$a->code.') · '.money($a->balance(), 'BDT', false)])->all())
                ->helperText(__('Only affiliates with money ready to pay are listed.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('affiliate.user:id,name,email'))
            ->columns([
                TextColumn::make('affiliate.user.name')->label(__('admin.affiliates.label'))->weight('bold')
                    ->description(fn (AffiliatePayout $record) => $record->affiliate?->user?->email),
                TextColumn::make('amount')->label(__('Amount'))->formatStateUsing(fn ($state) => money($state, 'BDT', false))->weight('bold'),
                TextColumn::make('method')->label(__('Method'))->formatStateUsing(fn ($state) => __('affiliates.methods.'.$state))->placeholder('—')
                    ->description(fn (AffiliatePayout $record) => trim(($record->details['account'] ?? '').' '.($record->details['name'] ?? ''))),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('affiliates.payout_statuses.'.$state))
                    ->color(fn ($state) => match ($state) {
                        'paid' => 'success', 'requested' => 'warning', default => 'gray'
                    }),
                TextColumn::make('reference')->label(__('Reference'))->placeholder('—')->copyable(),
                TextColumn::make('created_at')->label(__('Requested'))->date('d M Y')->sortable(),
                TextColumn::make('paid_at')->label(__('Paid'))->date('d M Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(AffiliatePayout::STATUSES)->mapWithKeys(fn ($s) => [$s => __('affiliates.payout_statuses.'.$s)])->all()),
            ])
            ->recordActions([
                Action::make('markPaid')->label(__('Mark as paid'))->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (AffiliatePayout $record) => $record->status === 'requested' && static::userCan('payouts'))
                    ->modalDescription(fn (AffiliatePayout $record) => __('Send :amount to :method :account first, then enter the transaction ID.', [
                        'amount' => money($record->affiliate->balance(), 'BDT', false),
                        'method' => __('affiliates.methods.'.($record->method ?? $record->affiliate->payout_method ?? 'bank')),
                        'account' => $record->details['account'] ?? $record->affiliate->payout_details['account'] ?? '',
                    ]))
                    ->schema([TextInput::make('reference')->label(__('Transaction ID / reference'))->required()->maxLength(190)])
                    ->action(function (AffiliatePayout $record, array $data) {
                        app(AffiliateService::class)->markPaid($record, $data['reference'], auth('admin')->user());
                        Notification::make()->title(__('Payout recorded. The affiliate was e-mailed.'))->success()->send();
                    }),
                Action::make('cancel')->label(__('Cancel'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (AffiliatePayout $record) => $record->status === 'requested' && static::userCan('payouts'))
                    ->requiresConfirmation()
                    ->action(fn (AffiliatePayout $record) => $record->update(['status' => 'cancelled'])),
                Action::make('commissions')->label(__('Commissions'))->icon('heroicon-o-list-bullet')->color('gray')
                    ->url(fn (AffiliatePayout $record) => AffiliateCommissionResource::getUrl('index', ['filters' => ['affiliate_id' => ['value' => $record->affiliate_id]]])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAffiliatePayouts::route('/')];
    }
}
