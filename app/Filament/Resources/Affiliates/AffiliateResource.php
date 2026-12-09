<?php

namespace App\Filament\Resources\Affiliates;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Affiliate;
use App\Models\User;
use App\Services\Affiliates\AffiliateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** People who promote ShebaFile: approve applications, set rates, see what they earned. */
class AffiliateResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'affiliates';

    protected static ?string $model = Affiliate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('admin.affiliates.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.affiliates.plural');
    }

    public static function canViewAny(): bool
    {
        return feature('affiliates') && static::userCan('view');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // keep the history of commissions and payouts
    }

    public static function getNavigationBadge(): ?string
    {
        // Counted at most once a minute: the menu is drawn on every admin page.
        $pending = Cache::remember('nav.badge.affiliate', 60, fn () => Affiliate::query()->where('status', 'pending')->count());

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'active' => 'success', 'pending' => 'warning', 'suspended' => 'gray', default => 'danger',
        };
    }

    public static function methodOptions(): array
    {
        return collect(Affiliate::PAYOUT_METHODS)->mapWithKeys(fn ($m) => [$m => __('affiliates.methods.'.$m)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('user_id')->label(__('Customer'))->required()->searchable()->native(false)
                ->hiddenOn('edit')
                ->getSearchResultsUsing(fn (string $search) => User::query()->where(fn ($q) => $q->where('email', 'like', "%$search%")->orWhere('name', 'like', "%$search%"))
                    ->whereDoesntHave('affiliate')->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->email])->all())
                ->getOptionLabelUsing(fn ($value) => User::query()->find($value)?->email),
            TextInput::make('code')->label(__('Referral code'))->maxLength(40)->alphaNum()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule)
                ->dehydrateStateUsing(fn ($state) => filled($state) ? mb_strtolower($state) : null)
                ->helperText(__('Used in links: ?ref=CODE. Empty = made from the name.')),
            Select::make('status')->label(__('admin.common.status'))->native(false)->required()->default('active')
                ->options(collect(Affiliate::STATUSES)->mapWithKeys(fn ($s) => [$s => __('affiliates.statuses.'.$s)])->all()),
            TextInput::make('commission_rate')->label(__('Commission %'))->numeric()->minValue(0)->maxValue(90)->suffix('%')
                ->placeholder(fn () => (string) setting('affiliates.commission_rate', 10))->helperText(__('Empty = the default rate.')),
            Select::make('payout_method')->label(__('Payout method'))->native(false)->options(static::methodOptions()),
            TextInput::make('payout_details.account')->label(__('Account / wallet number'))->maxLength(255),
            TextInput::make('payout_details.name')->label(__('Account name'))->maxLength(120),
            TextInput::make('website')->label(__('Website or page'))->maxLength(255),
            Textarea::make('promotion_plan')->label(__('How they promote'))->rows(3)->disabled()->columnSpanFull()->hiddenOn('create'),
            Textarea::make('admin_note')->label(__('Note for the team'))->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user:id,name,email')
                ->withSum(['commissions as balance' => fn ($q) => $q->where('status', 'approved')->whereNull('payout_id')], 'amount')
                ->withSum(['commissions as pending_total' => fn ($q) => $q->where('status', 'pending')], 'amount')
                ->withCount(['commissions as orders_count' => fn ($q) => $q->whereIn('status', ['pending', 'approved', 'paid'])->where('source', '!=', 'clawback')]))
            ->columns([
                TextColumn::make('user.name')->label(__('Customer'))->weight('bold')->searchable(['name', 'email'])
                    ->description(fn (Affiliate $record) => $record->user?->email),
                TextColumn::make('code')->label(__('Code'))->copyable()->copyableState(fn (Affiliate $record) => $record->link())->searchable(),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('affiliates.statuses.'.$state))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('commission_rate')->label('%')->state(fn (Affiliate $record) => $record->rate().'%'),
                TextColumn::make('clicks')->label(__('Clicks'))->numeric()->sortable(),
                TextColumn::make('orders_count')->label(__('Orders'))->numeric()->sortable(),
                TextColumn::make('pending_total')->label(__('Pending'))->formatStateUsing(fn ($state) => money($state ?? 0, 'BDT', false)),
                TextColumn::make('balance')->label(__('To pay'))->formatStateUsing(fn ($state) => money($state ?? 0, 'BDT', false))->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(Affiliate::STATUSES)->mapWithKeys(fn ($s) => [$s => __('affiliates.statuses.'.$s)])->all()),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Affiliate $record) => in_array($record->status, ['pending', 'suspended', 'rejected'], true) && static::userCan('manage'))
                    ->action(fn (Affiliate $record) => app(AffiliateService::class)->approve($record)),
                Action::make('reject')->label(__('Reject'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Affiliate $record) => $record->status === 'pending' && static::userCan('manage'))
                    ->requiresConfirmation()
                    ->action(fn (Affiliate $record) => $record->update(['status' => 'rejected'])),
                Action::make('suspend')->label(__('Pause'))->icon('heroicon-o-pause')->color('gray')
                    ->visible(fn (Affiliate $record) => $record->status === 'active' && static::userCan('manage'))
                    ->requiresConfirmation()->modalDescription(__('New sales will not earn commission. Money already earned can still be paid.'))
                    ->action(fn (Affiliate $record) => $record->update(['status' => 'suspended'])),
                EditAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAffiliates::route('/')];
    }
}
