<?php

use App\Http\Controllers\AdminApi\AdminApiController as A;
use Illuminate\Support\Facades\Route;

// Ukryte API administracyjne — ładowane w bootstrap/app.php pod /api/{ADMIN_API_PREFIX}/v1, bez ważnego tokenu 404.
Route::get('stats', [A::class, 'stats']);
Route::get('activities', [A::class, 'activities']);
Route::post('renewals/run', [A::class, 'runRenewals']);

Route::get('customers', [A::class, 'customers']);
Route::post('customers', [A::class, 'storeCustomer']);
Route::get('customers/{id}', [A::class, 'customer'])->whereNumber('id');
Route::patch('customers/{id}', [A::class, 'updateCustomer'])->whereNumber('id');
Route::delete('customers/{id}', [A::class, 'deleteCustomer'])->whereNumber('id');

Route::get('sites', [A::class, 'sites']);
Route::post('sites', [A::class, 'storeSite']);
Route::get('sites/{id}', [A::class, 'site'])->whereNumber('id');
Route::patch('sites/{id}', [A::class, 'updateSite'])->whereNumber('id');
Route::delete('sites/{id}', [A::class, 'deleteSite'])->whereNumber('id');
Route::post('sites/{id}/token', [A::class, 'siteToken'])->whereNumber('id');

Route::get('products', [A::class, 'products']);
Route::post('products', [A::class, 'storeProduct']);
Route::patch('products/{id}', [A::class, 'updateProduct']);

Route::get('subscriptions', [A::class, 'subscriptions']);
Route::post('subscriptions', [A::class, 'storeSubscription']);
Route::patch('subscriptions/{id}', [A::class, 'updateSubscription'])->whereNumber('id');
Route::post('subscriptions/{id}/cancel', [A::class, 'cancelSubscription'])->whereNumber('id');

Route::get('orders', [A::class, 'ordersIndex']);
Route::post('orders', [A::class, 'storeOrder']);
Route::get('orders/{id}', [A::class, 'order'])->whereNumber('id');
Route::patch('orders/{id}', [A::class, 'updateOrder'])->whereNumber('id');
Route::post('orders/{id}/pay', [A::class, 'payOrder'])->whereNumber('id');
Route::post('orders/{id}/cancel', [A::class, 'cancelOrder'])->whereNumber('id');

Route::get('licenses', [A::class, 'licenses']);
Route::post('licenses', [A::class, 'storeLicense']);
Route::get('licenses/{id}', [A::class, 'license'])->whereNumber('id');
Route::post('licenses/{id}/renew', [A::class, 'renewLicense'])->whereNumber('id');
Route::post('licenses/{id}/revoke', [A::class, 'revokeLicense'])->whereNumber('id');
