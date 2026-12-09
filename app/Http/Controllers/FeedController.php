<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CurrencyManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Product catalogue feeds (RSS 2.0 with the g: namespace), accepted by
 * Facebook Commerce Manager and Google Merchant Center.
 *   /feeds/facebook.xml, /feeds/google.xml  ?lang=en  ?currency=USD
 */
class FeedController extends Controller
{
    public function products(Request $request, CurrencyManager $currencies, string $channel): Response
    {
        $locale = in_array($request->query('lang'), array_keys(config('shebafile.locales')), true) ? $request->query('lang') : 'bn';
        $currency = in_array($request->query('currency'), $currencies->activeCodes(), true) ? $request->query('currency') : 'BDT';

        $xml = Cache::remember("feed:{$channel}:{$locale}:{$currency}", now()->addHour(), function () use ($locale, $currency, $currencies) {
            $products = Product::query()->live()->inCatalog()->where('regular_price', '>', 0)
                ->with('categories:id,name')->orderBy('id')->get();

            return view('feeds.products', [
                'products' => $products,
                'locale' => $locale,
                'currency' => $currency,
                'price' => fn (float $bdt) => number_format($currency === 'BDT' ? $bdt : $currencies->convert($bdt, $currency), 2, '.', '').' '.$currency,
            ])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
