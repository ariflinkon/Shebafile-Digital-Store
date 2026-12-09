{{-- Invoice PDF (mPDF: tables and simple CSS only). Rendered in the order's language. --}}
@php
    $bdt = fn ($amount) => ($locale === 'bn' ? '৳ ' : 'BDT ').number_format((float) $amount, 2);
    $paid = $order->isPaid() || in_array($order->status, ['refunded'], true);
@endphp
<html>
<head>
<style>
    body { font-family: freesans; font-size: 9.5pt; color: #1F1A33; }
    .muted { color: #6B6680; }
    h1 { font-size: 20pt; color: #1B1356; margin: 0; letter-spacing: 1px; }
    .badge { font-size: 9pt; font-weight: bold; padding: 3px 8px; border: 1.2px solid #13804A; color: #13804A; }
    .badge-due { border-color: #B45309; color: #B45309; }
    .badge-refund { border-color: #D3263F; color: #D3263F; }
    table { border-collapse: collapse; width: 100%; }
    .meta td { padding: 2px 0; vertical-align: top; }
    .items th { background: #1B1356; color: #fff; font-size: 8.5pt; text-align: left; padding: 7px 8px; }
    .items td { padding: 8px; border-bottom: 0.6px solid #E4E0EE; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { padding: 4px 8px; }
    .grand td { font-size: 11.5pt; font-weight: bold; color: #1B1356; border-top: 1.2px solid #1B1356; padding-top: 7px; }
    .box { background: #F6F2FB; padding: 10px 12px; }
    .footer { font-size: 8pt; color: #6B6680; text-align: center; }
</style>
</head>
<body>

<table>
    <tr>
        <td style="width: 55%; vertical-align: top;">
            @if ($logo)
                <img src="{{ $logo }}" style="height: 34px;" />
            @else
                <h1>{{ $seller['name'] }}</h1>
            @endif
            <div style="margin-top: 8px; line-height: 1.5;">
                <strong>{{ $seller['name'] }}</strong><br>
                @if ($seller['address']){!! nl2br(e($seller['address'])) !!}<br>@endif
                @if ($seller['email']){{ $seller['email'] }}@endif
                @if ($seller['phone']) · {{ $seller['phone'] }}@endif
                @if ($seller['bin'])<br>{{ __('invoice.bin') }}: {{ $seller['bin'] }}@endif
            </div>
        </td>
        <td style="width: 45%; text-align: right; vertical-align: top;">
            <h1>{{ $paid ? __('invoice.title') : __('invoice.proforma') }}</h1>
            <div style="margin-top: 6px;">
                @if ($order->status === 'refunded')
                    <span class="badge badge-refund">{{ __('invoice.refunded') }}</span>
                @elseif ($paid)
                    <span class="badge">{{ __('invoice.paid') }}</span>
                @else
                    <span class="badge badge-due">{{ __('invoice.due') }}</span>
                @endif
            </div>
            <table class="meta" style="margin-top: 10px;">
                <tr><td class="muted" style="text-align: right;">{{ __('invoice.number') }}</td><td class="num" style="width: 45%;"><strong>{{ $number }}</strong></td></tr>
                <tr><td class="muted" style="text-align: right;">{{ __('invoice.order') }}</td><td class="num">{{ $order->number }}</td></tr>
                <tr><td class="muted" style="text-align: right;">{{ __('invoice.date') }}</td><td class="num">{{ ($order->paid_at ?? $order->created_at)->timezone(config('app.timezone'))->format('d M Y') }}</td></tr>
                @if ($paid && $order->payment_method_title)
                    <tr><td class="muted" style="text-align: right;">{{ __('invoice.payment') }}</td><td class="num">{{ $order->payment_method_title }}</td></tr>
                @endif
                @if ($order->transaction_id)
                    <tr><td class="muted" style="text-align: right;">{{ __('invoice.transaction') }}</td><td class="num">{{ $order->transaction_id }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<div class="box" style="margin-top: 16px;">
    <span class="muted">{{ __('invoice.bill_to') }}</span><br>
    <strong>{{ $order->customer_name ?: $order->customer_email }}</strong><br>
    {{ $order->customer_email }}@if ($order->customer_phone) · {{ $order->customer_phone }}@endif
    @if (! empty($order->billing['company']))<br>{{ $order->billing['company'] }}@endif
    @if (! empty($order->billing['address']))<br>{{ $order->billing['address'] }}@endif
</div>

<table class="items" style="margin-top: 16px;">
    <thead>
        <tr>
            <th style="width: 58%;">{{ __('invoice.item') }}</th>
            <th class="num" style="width: 10%;">{{ __('invoice.qty') }}</th>
            <th class="num" style="width: 16%;">{{ __('invoice.price') }}</th>
            <th class="num" style="width: 16%;">{{ __('invoice.amount') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->name }}@if ($item->sku)<br><span class="muted">SKU {{ $item->sku }}</span>@endif</td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="num">{{ $bdt($item->unit_price) }}</td>
                <td class="num">{{ $bdt($item->unit_price * $item->quantity) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="margin-top: 8px;">
    <tr><td style="width: 60%;"></td><td class="muted">{{ __('invoice.subtotal') }}</td><td class="num">{{ $bdt($order->subtotal) }}</td></tr>
    @if ((float) $order->discount_total > 0)
        <tr><td></td><td class="muted">{{ __('invoice.discount') }}@if ($order->coupon_codes) ({{ implode(', ', $order->coupon_codes) }})@endif</td><td class="num">− {{ $bdt($order->discount_total) }}</td></tr>
    @endif
    @if ((float) $order->gift_card_total > 0)
        <tr><td></td><td class="muted">{{ __('invoice.gift_card') }}</td><td class="num">− {{ $bdt($order->gift_card_total) }}</td></tr>
    @endif
    <tr class="grand"><td></td><td>{{ $paid ? __('invoice.total_paid') : __('invoice.total_due') }}</td><td class="num">{{ $bdt($order->total) }}</td></tr>
    @if ($vat)
        <tr><td></td><td class="muted" colspan="2" style="font-size: 8.5pt;">{{ __('invoice.vat_included', ['rate' => rtrim(rtrim(number_format($vat['rate'], 2), '0'), '.'), 'amount' => $bdt($vat['amount'])]) }}</td></tr>
    @endif
    @if ((float) $order->refunded_total > 0)
        <tr><td></td><td class="muted">{{ __('invoice.refunded_amount') }}</td><td class="num">− {{ $bdt($order->refunded_total) }}</td></tr>
    @endif
    @if ($order->display_currency && $order->display_currency !== 'BDT' && $order->exchange_rate)
        <tr><td></td><td class="muted" colspan="2" style="font-size: 8.5pt;">{{ __('invoice.charged_in_bdt', ['currency' => $order->display_currency]) }}</td></tr>
    @endif
</table>

<div style="margin-top: 26px; line-height: 1.5;">
    <strong>{{ __('invoice.thanks') }}</strong><br>
    <span class="muted">{{ __('invoice.digital_note') }}</span>
    @if ($footer)<br><br>{!! nl2br(e($footer)) !!}@endif
</div>

<htmlpagefooter name="f">
    <div class="footer">{{ $seller['name'] }} · {{ url('/') }} · {{ $number }} · {PAGENO}/{nbpg}</div>
</htmlpagefooter>
<sethtmlpagefooter name="f" value="on" />
</body>
</html>
