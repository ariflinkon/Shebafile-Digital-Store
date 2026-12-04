<?php

use App\Http\Controllers\Api\LicenseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API
|--------------------------------------------------------------------------
| License checks for software sold in the store. The store REST API and
| webhooks arrive with the system phase.
*/

Route::prefix('v1/licenses')->middleware('throttle:30,1')->group(function () {
    Route::post('/activate', [LicenseController::class, 'activate'])->name('api.licenses.activate');
    Route::post('/deactivate', [LicenseController::class, 'deactivate'])->name('api.licenses.deactivate');
    Route::post('/check', [LicenseController::class, 'check'])->name('api.licenses.check');
});
