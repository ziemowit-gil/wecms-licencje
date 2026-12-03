<?php

use App\Http\Controllers\Api\LicenseCheckController;
use App\Http\Controllers\Api\ModuleCheckController;
use App\Http\Controllers\Api\P24NotifyController;
use App\Http\Controllers\Api\SiteApiController;
use Illuminate\Support\Facades\Route;

Route::post('v1/licenses/check', LicenseCheckController::class)
    ->middleware('throttle:30,1')
    ->name('api.licenses.check');

Route::post('v1/modules/{module}/check', ModuleCheckController::class)
    ->where('module', '[a-z0-9_]+')
    ->middleware('throttle:30,1')
    ->name('api.modules.check');

Route::middleware('throttle:60,1')->group(function () {
    Route::post('v1/sites/sync', [SiteApiController::class, 'sync'])->name('api.sites.sync');
    Route::post('v1/orders', [SiteApiController::class, 'order'])->name('api.orders.store');
});

Route::post('v1/p24/notify', P24NotifyController::class)->name('api.p24.notify');
