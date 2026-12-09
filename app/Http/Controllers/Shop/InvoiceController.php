<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Invoices\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invoice PDF for the customer: from their account, or from the order page link (order key). */
class InvoiceController extends Controller
{
    public function show(Request $request, Order $order, InvoiceService $invoices): Response
    {
        $byKey = $order->order_key && hash_equals($order->order_key, (string) $request->query('key'));
        $user = $request->user('web');
        $byOwner = $user && Order::query()->ownedBy($user)->whereKey($order->id)->exists();
        abort_unless($byKey || $byOwner, 404);

        return response($invoices->pdf($order, app()->getLocale()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$invoices->filename($order).'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
