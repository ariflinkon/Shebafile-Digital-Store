<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Actions\ExportCsvAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Services\Orders\OrderAdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualOrder')->label(__('New order'))->icon('heroicon-o-plus')
                ->authorize(fn () => auth('admin')->user()?->can('orders.create'))
                ->modalWidth('4xl')
                ->modalDescription(__('For sales made by phone, Facebook or bKash, gifts and replacements. The customer gets an account if they do not have one.'))
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('name')->label(__('Customer name'))->required()->maxLength(120),
                        TextInput::make('email')->label(__('E-mail'))->email()->required()->maxLength(191),
                        TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(20),
                    ]),
                    Repeater::make('items')->label(__('Products'))->minItems(1)->defaultItems(1)->columns(4)->addActionLabel(__('Add product'))
                        ->schema([
                            Select::make('product_id')->label(__('Product'))->required()->searchable()->live()->columnSpan(2)
                                ->getSearchResultsUsing(fn (string $search) => Product::query()->whereIn('status', ['published', 'private', 'scheduled'])
                                    ->where(fn ($query) => $query->where('name', 'like', "%$search%")->orWhere('sku', $search)->orWhere('slug', 'like', "%$search%"))
                                    ->limit(30)->get(['id', 'name', 'regular_price', 'sale_price'])->mapWithKeys(fn ($p) => [$p->id => t($p->name).' · '.money($p->price(), 'BDT', false)])->all())
                                ->getOptionLabelUsing(fn ($value) => t(Product::query()->find($value)?->name)),
                            Select::make('variant_id')->label(__('Tier'))->native(false)
                                ->options(fn (Get $get) => $get('product_id') ? Product::query()->find($get('product_id'))?->variants()->where('is_active', true)->get()
                                    ->mapWithKeys(fn ($v) => [$v->id => t($v->name).' · '.money($v->price(), 'BDT', false)])->all() ?? [] : [])
                                ->visible(fn (Get $get) => $get('product_id') && Product::query()->find($get('product_id'))?->variants()->where('is_active', true)->exists()),
                            TextInput::make('unit_price')->label(__('Price'))->numeric()->minValue(0)->prefix('৳')->placeholder(__('Store price')),
                        ]),
                    Grid::make(3)->schema([
                        TextInput::make('discount')->label(__('Discount'))->numeric()->minValue(0)->prefix('৳'),
                        Toggle::make('paid')->label(__('Already paid'))->default(true)->live()->inline(false),
                        Toggle::make('send_email')->label(__('E-mail the download links'))->default(true)->inline(false),
                        Select::make('payment_method')->label(__('Paid with'))->native(false)->default('bkash')
                            ->options(['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'bank' => __('Bank'), 'cash' => __('Cash'), 'free' => __('Free / gift'), 'manual' => __('Other')])
                            ->visible(fn (Get $get) => (bool) $get('paid')),
                        TextInput::make('transaction_id')->label(__('Transaction ID'))->maxLength(80)->visible(fn (Get $get) => (bool) $get('paid')),
                    ]),
                    Textarea::make('note')->label(__('Note (staff only)'))->rows(2),
                ])
                ->action(function (array $data) {
                    $order = app(OrderAdminService::class)->createManual($data, auth('admin')->user());
                    Notification::make()->title(__('Order :number created.', ['number' => $order->number]))->success()->send();
                    $this->redirect(OrderResource::getUrl('view', ['record' => $order]));
                }),
            ExportCsvAction::make('orders', 'orders.export', [
                'number' => fn (Order $o) => $o->number,
                'status' => fn (Order $o) => $o->status,
                'created_at' => fn (Order $o) => $o->created_at,
                'paid_at' => fn (Order $o) => $o->paid_at,
                'customer_name' => fn (Order $o) => $o->customer_name,
                'customer_email' => fn (Order $o) => $o->customer_email,
                'customer_phone' => fn (Order $o) => $o->customer_phone,
                'items' => fn (Order $o) => $o->items->map(fn ($i) => $i->name.' x'.$i->quantity)->implode('; '),
                'subtotal_bdt' => fn (Order $o) => $o->subtotal,
                'discount_bdt' => fn (Order $o) => $o->discount_total,
                'total_bdt' => fn (Order $o) => $o->total,
                'refunded_bdt' => fn (Order $o) => $o->refunded_total,
                'coupons' => fn (Order $o) => (array) $o->coupon_codes,
                'payment_method' => fn (Order $o) => $o->payment_method_title ?: $o->payment_method,
                'transaction_id' => fn (Order $o) => $o->transaction_id,
                'source' => fn (Order $o) => ((array) $o->attribution)['utm_source'] ?? null,
                'created_via' => fn (Order $o) => $o->created_via,
            ], ['items']),
        ];
    }

    /** Status tabs show live orders only; deleted orders wait in the Trash tab. */
    public function getTabs(): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $live = fn (Builder $query) => $query->whereNull($query->getModel()->getQualifiedDeletedAtColumn());

        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())->modifyQueryUsing($live)];
        foreach (Order::STATUSES as $status) {
            if ($counts->get($status)) {
                $tabs[$status] = Tab::make(__("admin.orders.status.{$status}"))
                    ->badge($counts->get($status))
                    ->modifyQueryUsing(fn (Builder $query) => $live($query)->where('status', $status));
            }
        }
        $trashed = Order::onlyTrashed()->count();
        $tabs['trash'] = Tab::make(__('Trash'))->icon('heroicon-o-trash')
            ->badge($trashed ?: null)->badgeColor('danger')
            ->modifyQueryUsing(fn (Builder $query) => $query->onlyTrashed());

        return $tabs;
    }
}
