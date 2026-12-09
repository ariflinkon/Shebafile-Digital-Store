{{-- Orders as a table that stacks on phones. Expects $orders (with items). --}}
@if ($orders->isEmpty())
    <div class="empty">
        <x-ico n="receipt" class="two"/>
        <p>{{ __('account.orders.empty') }}</p>
        <a class="btn sm" href="{{ route('shop') }}">{{ __('checkout.continue_shopping') }}</a>
    </div>
@else
    <div class="tbl">
        <table class="stack">
            <thead><tr><th>#</th><th>{{ __('account.orders.date') }}</th><th>{{ __('store.acc.product') }}</th><th>{{ __('checkout.total') }}</th><th>{{ __('account.orders.status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($orders as $order)
                    @php($tone = match (true) { $order->isPaid() => 'p-ok', in_array($order->status, ['pending', 'on_hold', 'processing'], true) => 'p-wait', default => 'p-no' })
                    <tr>
                        <td data-l="#" class="n"><a href="{{ route('account.orders.show', $order->number) }}"><b>{{ $order->number }}</b></a></td>
                        <td data-l="{{ __('account.orders.date') }}" class="n">{{ bn_digits($order->created_at->translatedFormat('j M Y')) }}</td>
                        <td data-l="{{ __('store.acc.product') }}">{{ \Illuminate\Support\Str::limit($order->items->pluck('name')->join(', '), 70) }}</td>
                        <td data-l="{{ __('checkout.total') }}" class="n">{{ money($order->total, 'BDT', false) }}</td>
                        <td data-l="{{ __('account.orders.status') }}"><span class="pill {{ $tone }}">{{ __('account.orders.statuses.'.$order->status) }}</span></td>
                        <td class="n"><span class="row nw"><a class="btn out sm" href="{{ route('account.orders.show', $order->number) }}">{{ __('store.acc.view') }}</a>@if (Route::has('order.invoice') && $order->order_key)<a class="ib" href="{{ route('order.invoice', [$order, 'key' => $order->order_key]) }}" target="_blank" rel="noopener" aria-label="{{ __('store.acc.invoice') }}" title="{{ __('store.acc.invoice') }}"><x-ico n="receipt"/></a>@endif</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
