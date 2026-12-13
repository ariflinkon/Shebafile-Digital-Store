<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\PlacedInNavigation;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderNote;
use App\Models\Payment;
use App\Services\Delivery\DeliveryService;
use App\Services\Invoices\InvoiceService;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** Orders (WooCommerce-style statuses). Orders are created by checkout; admins view, change status and add notes. */
class OrderResource extends Resource
{
    use AuthorizesWithPermissions;
    use PlacedInNavigation;

    protected static string $permissionGroup = 'orders';

    protected static string $updatePermission = 'update';

    protected static string $deletePermission = 'update';

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = 'sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('admin.orders.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.orders.plural');
    }

    public static function canCreate(): bool
    {
        return false; // manual orders come with checkout (phase 3)
    }

    public static function getNavigationBadge(): ?string
    {
        // Counted at most once a minute: the menu is drawn on every admin page.
        $count = Cache::remember('nav.badge.order', 60, fn () => Order::query()->whereIn('status', ['processing', 'on_hold'])->count());

        return $count ? (string) $count : null;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'customer_email', 'customer_phone', 'customer_name', 'transaction_id'];
    }

    public static function bdt(mixed $amount): string
    {
        return money($amount, 'BDT', false);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make(__('admin.orders.items'))->schema([
                    RepeatableEntry::make('items')->hiddenLabel()->contained(false)->table([
                        RepeatableEntry\TableColumn::make(__('admin.orders.product')),
                        RepeatableEntry\TableColumn::make(__('admin.orders.qty'))->alignment('center'),
                        RepeatableEntry\TableColumn::make(__('admin.orders.unit_price'))->alignment('end'),
                        RepeatableEntry\TableColumn::make(__('admin.orders.line_total'))->alignment('end'),
                    ])->schema([
                        TextEntry::make('name')
                            ->url(fn (OrderItem $record) => $record->product_id
                                ? ProductResource::getUrl('edit', ['record' => $record->product_id]) : null)
                            ->helperText(fn (OrderItem $record) => ($record->meta['price_estimated'] ?? false) ? __('admin.orders.price_estimated') : null),
                        TextEntry::make('quantity')->alignCenter(),
                        TextEntry::make('unit_price')->alignEnd()->formatStateUsing(fn ($state) => static::bdt($state)),
                        TextEntry::make('total')->alignEnd()->formatStateUsing(fn ($state) => static::bdt($state)),
                    ]),
                    Grid::make(['default' => 2, 'md' => 5])->schema([
                        TextEntry::make('subtotal')->label(__('admin.orders.subtotal'))->formatStateUsing(fn ($state) => static::bdt($state)),
                        TextEntry::make('discount_total')->label(__('admin.orders.discount'))->formatStateUsing(fn ($state) => '− '.static::bdt($state)),
                        TextEntry::make('gift_card_total')->label(__('checkout.gift_card.paid_with'))->formatStateUsing(fn ($state) => '− '.static::bdt($state))
                            ->visible(fn ($record) => (float) $record->gift_card_total > 0),
                        TextEntry::make('fee_total')->label(__('admin.orders.fees'))->formatStateUsing(fn ($state) => static::bdt($state)),
                        TextEntry::make('refunded_total')->label(__('admin.orders.refunded'))->formatStateUsing(fn ($state) => static::bdt($state)),
                        TextEntry::make('total')->label(__('admin.orders.total'))->weight('bold')->size('lg')->formatStateUsing(fn ($state) => static::bdt($state)),
                    ]),
                    TextEntry::make('coupon_codes')->label(__('admin.orders.coupons'))->badge()->placeholder('—'),
                ]),
                Section::make(__('admin.payments.title'))->collapsible()
                    ->visible(fn (Order $record) => $record->created_via !== 'import')
                    ->schema([
                        RepeatableEntry::make('payments')->hiddenLabel()->contained(false)->placeholder(__('admin.payments.none'))->table([
                            RepeatableEntry\TableColumn::make(__('admin.payments.transaction')),
                            RepeatableEntry\TableColumn::make(__('admin.common.status')),
                            RepeatableEntry\TableColumn::make(__('admin.payments.method')),
                            RepeatableEntry\TableColumn::make(__('admin.payments.amount'))->alignment('end'),
                        ])->schema([
                            TextEntry::make('merchant_transaction_id')->copyable()
                                ->helperText(fn (Payment $record) => strtoupper($record->gateway).' · '.$record->mode.' · '.$record->created_at?->format('d M Y, h:i A')),
                            TextEntry::make('status')->badge()->color(fn (string $state) => match ($state) {
                                'success' => 'success', 'failed', 'error' => 'danger', 'cancelled' => 'gray', default => 'warning'
                            })->helperText(fn (Payment $record) => $record->error),
                            TextEntry::make('method')->placeholder('—'),
                            TextEntry::make('amount')->alignEnd()->formatStateUsing(fn ($state) => static::bdt($state)),
                        ]),
                    ]),
                Section::make(__('admin.delivery.title'))->collapsible()
                    ->visible(fn (Order $record) => $record->entitlements()->exists())
                    ->schema([
                        RepeatableEntry::make('entitlements')->hiddenLabel()->contained(false)->table([
                            RepeatableEntry\TableColumn::make(__('admin.orders.product')),
                            RepeatableEntry\TableColumn::make(__('admin.delivery.downloads'))->alignment('center'),
                            RepeatableEntry\TableColumn::make(__('admin.delivery.expires')),
                            RepeatableEntry\TableColumn::make(__('admin.common.status')),
                        ])->schema([
                            TextEntry::make('product.name')->getStateUsing(fn (Entitlement $record) => t($record->product?->name))
                                ->helperText(fn (Entitlement $record) => $record->last_downloaded_at
                                    ? __('admin.delivery.last_download', ['time' => $record->last_downloaded_at->diffForHumans()]) : null),
                            TextEntry::make('downloads_used')->alignCenter()
                                ->formatStateUsing(fn ($state, Entitlement $record) => $state.' / '.($record->download_limit ?? '∞')),
                            TextEntry::make('expires_at')->dateTime('d M Y')->placeholder(__('admin.delivery.lifetime')),
                            TextEntry::make('revoked_at')->badge()
                                ->getStateUsing(fn (Entitlement $record) => $record->blockReason() ?? 'active')
                                ->formatStateUsing(fn (string $state) => __("admin.delivery.state.{$state}"))
                                ->color(fn (string $state) => $state === 'active' ? 'success' : 'danger'),
                        ]),
                    ]),
                Section::make(__('admin.orders.notes'))->schema([
                    RepeatableEntry::make('notes')->hiddenLabel()->placeholder(__('admin.orders.no_notes'))->schema([
                        TextEntry::make('note')->hiddenLabel()
                            ->helperText(fn (OrderNote $record) => trim(
                                ($record->user?->name ?? __('admin.orders.system')).' · '.$record->created_at?->diffForHumans()
                                .($record->is_customer_visible ? ' · '.__('admin.orders.customer_visible') : ''))),
                    ]),
                ]),
            ]),
            Group::make()->columnSpan(['lg' => 1])->schema([
                Section::make(__('admin.orders.order'))->schema([
                    TextEntry::make('status')->label(__('admin.common.status'))->badge()
                        ->formatStateUsing(fn (string $state) => __("admin.orders.status.{$state}"))
                        ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray'),
                    TextEntry::make('created_at')->label(__('admin.orders.date'))->dateTime(),
                    TextEntry::make('paid_at')->label(__('admin.orders.paid_at'))->dateTime()->placeholder('—'),
                    TextEntry::make('payment_method_title')->label(__('admin.orders.payment_method'))
                        ->placeholder('—')->helperText(fn (Order $record) => $record->transaction_id ? 'Txn: '.$record->transaction_id : null),
                    TextEntry::make('created_via')->label(__('admin.orders.created_via'))->badge()->color('gray'),
                ]),
                Section::make(__('admin.orders.customer'))->schema([
                    TextEntry::make('customer_name')->label(__('admin.common.name'))->placeholder('—'),
                    TextEntry::make('customer_email')->label(__('admin.common.email'))->copyable()->placeholder('—'),
                    TextEntry::make('customer_phone')->label(__('admin.common.phone'))->copyable()->placeholder('—'),
                    TextEntry::make('user.name')->label(__('admin.orders.account'))->placeholder(__('admin.orders.guest'))
                        ->url(fn (Order $record) => $record->user_id
                            ? UserResource::getUrl('edit', ['record' => $record->user_id]) : null),
                    TextEntry::make('customer_note')->label(__('admin.orders.customer_note'))->placeholder('—'),
                    KeyValueEntry::make('meta.fields')->label(__('Checkout answers'))->visible(fn ($record) => filled($record->meta['fields'] ?? null))->columnSpanFull(),
                ]),
                Section::make(__('admin.orders.attribution'))->collapsed()->schema([
                    KeyValueEntry::make('attribution')->hiddenLabel()->placeholder('—'),
                    TextEntry::make('device_type')->label(__('admin.orders.device'))->placeholder('—'),
                    TextEntry::make('ip_address')->label('IP')->placeholder('—'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('items:id,order_id,name,quantity'))
            ->columns([
                TextColumn::make('number')->label('#')->weight('bold')->searchable()->sortable(),
                TextColumn::make('created_at')->label(__('admin.orders.date'))->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('customer_name')->label(__('admin.orders.customer'))
                    ->description(fn (Order $record) => $record->customer_email ?: $record->customer_phone)
                    ->searchable(['customer_name', 'customer_email', 'customer_phone']),
                TextColumn::make('items')->label(__('admin.orders.items'))->wrap()->limit(80)
                    ->getStateUsing(fn (Order $record) => $record->items
                        ->map(fn ($i) => $i->name.($i->quantity > 1 ? ' ×'.$i->quantity : ''))->join(', ')),
                TextColumn::make('status')->label(__('admin.common.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("admin.orders.status.{$state}"))
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('total')->label(__('admin.orders.total'))->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => static::bdt($state)),
                TextColumn::make('payment_method_title')->label(__('admin.orders.payment_method'))->toggleable()->limit(30),
                TextColumn::make('attribution.utm_source')->label('UTM source')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_via')->label(__('admin.orders.created_via'))->badge()->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.common.status'))->options(Order::statusOptions())->multiple(),
                SelectFilter::make('payment_method')->label(__('admin.orders.payment_method'))
                    ->options(fn () => Order::query()->whereNotNull('payment_method')->distinct()->orderBy('payment_method')
                        ->pluck('payment_method', 'payment_method')->all()),
                SelectFilter::make('created_via')->label(__('admin.orders.created_via'))
                    ->options(['checkout' => 'checkout', 'admin' => 'admin', 'api' => 'api', 'import' => 'import']),
                Filter::make('created_at')->schema([
                    DatePicker::make('from')->label(__('admin.orders.from'))->native(false),
                    DatePicker::make('until')->label(__('admin.orders.until'))->native(false),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            // Deleting moves an order to the Trash tab; from there it can be restored or deleted for good.
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make()->label(__('Move to trash'))->modalHeading(__('Move this order to the trash?'))
                    ->modalDescription(__('You can restore it from the Trash tab.'))->successNotificationTitle(__('Moved to trash'))
                    ->authorize(fn () => auth('admin')->user()?->can('orders.update')),
                RestoreAction::make()->authorize(fn () => auth('admin')->user()?->can('orders.update')),
                ForceDeleteAction::make()->label(__('Delete permanently'))->authorize(fn () => auth('admin')->user()?->can('orders.update')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setStatus')->label(__('admin.orders.change_status'))->icon('heroicon-o-arrow-path')
                        ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                        ->schema([Select::make('status')->label(__('admin.common.status'))->options(Order::statusOptions())->native(false)->required()])
                        ->requiresConfirmation()->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data) {
                            foreach ($records as $order) {
                                if ($order->status === $data['status']) {
                                    continue;
                                }
                                $old = $order->status;
                                $order->status = $data['status'];
                                $order->completed_at = $data['status'] === 'completed' ? ($order->completed_at ?? now()) : $order->completed_at;
                                $order->cancelled_at = $data['status'] === 'cancelled' ? now() : $order->cancelled_at;
                                $order->save();
                                $order->addNote(__('admin.orders.status_changed', ['from' => __("admin.orders.status.{$old}"), 'to' => __("admin.orders.status.{$data['status']}")]), auth('admin')->user());
                            }
                        }),
                    BulkAction::make('resendDelivery')->label(__('admin.delivery.resend'))->icon('heroicon-o-envelope')
                        ->authorize(fn () => auth('admin')->user()?->can('orders.resend_delivery'))
                        ->requiresConfirmation()->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $delivery = app(DeliveryService::class);
                            $sent = 0;
                            foreach ($records->filter->isPaid() as $order) {
                                $delivery->grant($order);
                                $sent += (int) $delivery->sendDeliveryEmail($order, now: false);
                            }
                            Notification::make()->title(__(':count e-mails queued.', ['count' => $sent]))->success()->send();
                        }),
                    BulkAction::make('invoices')->label(__('Download invoices'))->icon('heroicon-o-document-arrow-down')
                        ->action(function (Collection $records) {
                            $invoices = app(InvoiceService::class);
                            $zip = tempnam(sys_get_temp_dir(), 'inv');
                            $archive = new \ZipArchive;
                            $archive->open($zip, \ZipArchive::OVERWRITE);
                            foreach ($records->take(200) as $order) {
                                $archive->addFromString($invoices->filename($order), $invoices->pdf($order));
                            }
                            $archive->close();

                            return response()->download($zip, 'invoices-'.now()->format('Ymd-His').'.zip')->deleteFileAfterSend();
                        }),
                    DeleteBulkAction::make()->label(__('Move to trash'))->successNotificationTitle(__('Moved to trash'))
                        ->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                        ->hidden(fn ($livewire) => ($livewire->activeTab ?? null) === 'trash'),
                    RestoreBulkAction::make()->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                        ->visible(fn ($livewire) => ($livewire->activeTab ?? null) === 'trash'),
                    ForceDeleteBulkAction::make()->label(__('Delete permanently'))->authorize(fn () => auth('admin')->user()?->can('orders.update'))
                        ->visible(fn ($livewire) => ($livewire->activeTab ?? null) === 'trash'),
                ]),
            ])
            ->recordUrl(fn (Model $record) => static::getUrl('view', ['record' => $record]))
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];
    }
}
