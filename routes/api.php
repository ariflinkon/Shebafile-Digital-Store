<?php

use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\SmsDeviceController;
use App\Http\Controllers\Api\V1\StoreApiController as Api;
use App\Http\Middleware\AuthenticateSmsDevice;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API
|--------------------------------------------------------------------------
| License checks for software sold in the store, and the store REST API
| (API keys from Admin → Integrations; docs in README "REST API").
*/

Route::prefix('v1/licenses')->middleware('throttle:30,1')->group(function () {
    Route::post('/activate', [LicenseController::class, 'activate'])->name('api.licenses.activate');
    Route::post('/deactivate', [LicenseController::class, 'deactivate'])->name('api.licenses.deactivate');
    Route::post('/check', [LicenseController::class, 'check'])->name('api.licenses.check');
});

Route::prefix('v1')->middleware('throttle:api-key')->group(function () {
    Route::get('/me', [Api::class, 'me'])->middleware('api.token')->name('api.v1.me');
    Route::get('/orders', [Api::class, 'orders'])->middleware('api.token:orders:read')->name('api.v1.orders');
    Route::get('/orders/{order:number}', [Api::class, 'order'])->middleware('api.token:orders:read')->name('api.v1.orders.show');
    Route::patch('/orders/{order:number}', [Api::class, 'updateOrder'])->middleware('api.token:orders:write')->name('api.v1.orders.update');
    Route::get('/products', [Api::class, 'products'])->middleware('api.token:products:read')->name('api.v1.products');
    Route::get('/products/{product}', [Api::class, 'product'])->middleware('api.token:products:read')->name('api.v1.products.show');
    Route::get('/customers', [Api::class, 'customers'])->middleware('api.token:customers:read')->name('api.v1.customers');
    Route::get('/customers/{id}', [Api::class, 'customer'])->whereNumber('id')->middleware('api.token:customers:read')->name('api.v1.customers.show');
    Route::get('/coupons', [Api::class, 'coupons'])->middleware('api.token:coupons:read')->name('api.v1.coupons');
    Route::post('/coupons', [Api::class, 'storeCoupon'])->middleware('api.token:coupons:write')->name('api.v1.coupons.store');
    Route::get('/tickets', [Api::class, 'tickets'])->middleware('api.token:tickets:read')->name('api.v1.tickets');
    Route::get('/reports/sales', [Api::class, 'sales'])->middleware('api.token:reports:read')->name('api.v1.reports.sales');
});

// Own SMS / WhatsApp gateway: the Android SMS app (SIM) and the WhatsApp server fetch and report messages
// (docs/sms-gateway-api.md, docs/whatsapp-gateway-api.md). Same API as GeckoX, so the same app serves both sites.
Route::prefix('sms/v1')->group(function () {
    Route::post('pair', [SmsDeviceController::class, 'pair'])->middleware('throttle:10,1')->name('api.sms.pair');
    Route::middleware([AuthenticateSmsDevice::class, 'throttle:120,1'])->group(function () {
        Route::post('heartbeat', [SmsDeviceController::class, 'heartbeat'])->name('api.sms.heartbeat');
        Route::post('messages/claim', [SmsDeviceController::class, 'claim'])->name('api.sms.claim');
        Route::post('messages/report', [SmsDeviceController::class, 'report'])->name('api.sms.report');
        Route::post('inbox', [SmsDeviceController::class, 'inbox'])->name('api.sms.inbox');
        Route::post('whatsapp/link', [SmsDeviceController::class, 'whatsappLink'])->name('api.sms.whatsapp-link');
    });
});
