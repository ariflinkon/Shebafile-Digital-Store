<?php

namespace App\Filament\Resources\Automations;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Automation;
use App\Models\MessageTemplate;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** "When X happens, wait N minutes, send template T": abandoned checkout, unpaid order, follow-up, expiry, win-back. */
class AutomationResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'marketing';

    protected static ?string $model = Automation::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|UnitEnum|null $navigationGroup = 'marketing';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('admin.marketing.automations.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.marketing.automations.plural');
    }

    public static function triggerOptions(): array
    {
        return collect(Automation::TRIGGERS)->mapWithKeys(fn ($t) => [$t => __('admin.marketing.triggers.'.$t)])->all();
    }

    public static function delayLabel(int $minutes): string
    {
        return match (true) {
            $minutes === 0 => __('Instant'),
            $minutes >= 1440 && $minutes % 1440 === 0 => trans_choice(':count day|:count days', intdiv($minutes, 1440)),
            $minutes >= 60 && $minutes % 60 === 0 => trans_choice(':count hour|:count hours', intdiv($minutes, 60)),
            default => trans_choice(':count minute|:count minutes', $minutes),
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('admin.common.name'))->required()->maxLength(190),
            Select::make('trigger')->label(__('When'))->options(static::triggerOptions())->required()->live()->native(false)
                // Thank-you / welcome messages go to every buyer; requiring the offers tick box silently skipped most of them.
                ->afterStateUpdated(fn ($state, Set $set, string $operation) => $operation === 'create' && $state === 'order_paid' ? $set('require_consent', false) : null),
            TextInput::make('delay_minutes')->label(fn (Get $get) => $get('trigger') === 'access_expiring' ? __('Minutes before access ends') : __('Wait (minutes)'))
                ->numeric()->minValue(0)->required()->default(60)
                ->helperText(fn (Get $get) => ($get('trigger') === 'order_paid' ? __('0 = Instant / immediate: sent the moment the payment is confirmed.').' ' : __('0 = Instant / immediate.').' ')
                    .__('1 hour = 60, 1 day = 1440, 30 days = 43200.')),
            Radio::make('channel')->label(__('Channel'))->options(MessageTemplateResource::channelOptions())->inline()->required()->live()->default('email')
                ->afterStateUpdated(fn ($set) => $set('template_id', null)),
            Select::make('template_id')->label(__('admin.marketing.templates.label'))->required()->native(false)
                ->options(fn (Get $get) => MessageTemplate::query()->where('channel', $get('channel'))->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('coupon_code')->label(__('Coupon for {coupon}'))->maxLength(40),
            Section::make(__('Only when'))->columnSpanFull()->columns(2)->collapsible()->schema([
                Select::make('conditions.product_ids')->label(__('Products'))->multiple()->searchable()
                    ->options(fn () => Product::query()->orderByDesc('sales_count')->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all())
                    ->helperText(__('Empty = any product.'))
                    ->visible(fn (Get $get) => $get('trigger') !== 'win_back'),
                TextInput::make('conditions.min_total')->label(__('Order / cart value at least (৳)'))->numeric()->minValue(0)
                    ->visible(fn (Get $get) => in_array($get('trigger'), ['cart_abandoned', 'payment_pending', 'order_paid'], true)),
            ]),
            Toggle::make('require_consent')->label(__('Only to customers who agreed to offers'))->default(fn (Get $get) => $get('trigger') !== 'order_paid')
                ->helperText(__('SMS and WhatsApp always need consent. E-mail reminders about the customer\'s own unpaid order may go without it.')),
            Toggle::make('is_active')->label(__('admin.common.active')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['messages', 'messages as sent_count' => fn ($q) => $q->where('status', 'sent')]))
            ->columns([
                TextColumn::make('name')->label(__('admin.common.name'))->searchable()->weight('bold')
                    ->description(fn (Automation $record) => __('admin.marketing.triggers.'.$record->trigger).' · '.static::delayLabel($record->delay_minutes)),
                TextColumn::make('channel')->label(__('Channel'))->badge()->color('gray')->formatStateUsing(fn ($state) => __('admin.marketing.channels.'.$state)),
                TextColumn::make('sent_count')->label(__('Sent'))->numeric(),
                ToggleColumn::make('is_active')->label(__('admin.common.active')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAutomations::route('/')];
    }
}
