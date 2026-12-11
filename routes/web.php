<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FreeTokenController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\LogtoController;
use App\Http\Controllers\MailTemplateController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentPageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

// Publiczna strona płatności (link z CMS / e-maila) — token zamówienia zamiast logowania.
Route::get('platnosc/{token}', [PaymentPageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('pay.show');
Route::post('platnosc/{token}/online', [PaymentPageController::class, 'online'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('pay.online');
Route::get('platnosc/{token}/dokument/{kind}', [PaymentPageController::class, 'document'])->where(['token' => '[A-Za-z0-9]{40}', 'kind' => 'proforma|faktura'])->name('pay.document');
Route::get('platnosc/{token}/powrot', [PaymentPageController::class, 'returned'])->where('token', '[A-Za-z0-9]{40}')->name('pay.return');

// Publiczny token dla bezpłatnej wersji SektorCMS (HUB_PUBLIC_TOKENS=false wyłącza stronę).
Route::get('darmowy-token', [FreeTokenController::class, 'show'])->name('free-token.show');
Route::post('darmowy-token', [FreeTokenController::class, 'store'])->middleware('throttle:5,10')->name('free-token.store');

Route::middleware('guest')->group(function () {
    Route::get('logowanie', [AuthController::class, 'show'])->name('login');
    Route::post('logowanie', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('logowanie/logto', [LogtoController::class, 'redirect'])->middleware('throttle:20,1')->name('login.logto');
    Route::get('logowanie/logto/powrot', [LogtoController::class, 'callback'])->middleware('throttle:20,1')->name('login.logto.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('wyloguj', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('korespondencja', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::match(['get', 'post'], 'korespondencja/nowa', [CampaignController::class, 'create'])->name('campaigns.create');
    Route::post('korespondencja', [CampaignController::class, 'store'])->middleware('throttle:10,1')->name('campaigns.store');
    Route::get('korespondencja/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::post('korespondencja/{campaign}/wyslij', [CampaignController::class, 'sendNow'])->middleware('throttle:20,1')->name('campaigns.send-now');

    Route::get('helpdesk', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('helpdesk/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('helpdesk/{ticket}/odpowiedz', [TicketController::class, 'reply'])->middleware('throttle:30,1')->name('tickets.reply');
    Route::post('helpdesk/{ticket}/notatka', [TicketController::class, 'note'])->name('tickets.note');
    Route::post('helpdesk/{ticket}/stan', [TicketController::class, 'status'])->name('tickets.status');
    Route::post('helpdesk/{ticket}/przypisz', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('helpdesk/wiadomosc/{message}/ponow', [TicketController::class, 'retry'])->name('tickets.retry');
    Route::get('helpdesk/zalacznik/{attachment}', [TicketController::class, 'attachment'])->name('tickets.attachment');

    Route::post('klienci/helpdesk', [CustomerController::class, 'helpdeskSync'])->name('customers.helpdesk-sync');
    Route::resource('klienci', CustomerController::class)
        ->parameters(['klienci' => 'customer'])
        ->names('customers');

    Route::resource('licencje', LicenseController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['licencje' => 'license'])
        ->names('licenses');
    Route::get('licencje/{license}/nowy-klucz', [LicenseController::class, 'renewForm'])->name('licenses.renew-form');
    Route::post('licencje/{license}/nowy-klucz', [LicenseController::class, 'renew'])->name('licenses.renew');
    Route::post('licencje/{license}/uniewaznij', [LicenseController::class, 'revoke'])->name('licenses.revoke');
    Route::get('licencje/{license}/pobierz', [LicenseController::class, 'download'])->name('licenses.download');
    Route::delete('licencje/{license}', [LicenseController::class, 'destroy'])->name('licenses.destroy');

    Route::resource('witryny', SiteController::class)
        ->parameters(['witryny' => 'site'])
        ->names('sites');
    Route::post('witryny/{site}/sprawdz', [SiteController::class, 'check'])->middleware('throttle:20,1')->name('sites.check');
    Route::post('witryny/{site}/zaloguj', [SiteController::class, 'adminLogin'])->middleware('throttle:20,1')->name('sites.admin-login');
    Route::post('witryny/{site}/demo', [SiteController::class, 'demo'])->middleware('throttle:20,1')->name('sites.demo');
    Route::post('witryny/{site}/demo/przedluz', [SiteController::class, 'extendDemo'])->middleware('throttle:20,1')->name('sites.demo-extend');
    Route::post('witryny/{site}/demo/generuj', [SiteController::class, 'generateDemo'])->middleware('throttle:20,1')->name('sites.demo-generate');
    Route::post('witryny/{site}/demo/konta/wylacz', [SiteController::class, 'disableDemoAccounts'])->name('sites.demo-accounts-disable');
    Route::post('witryny/{site}/samodzielna', [SiteController::class, 'selfAdmin'])->name('sites.self-admin');
    Route::post('witryny/{site}/samodzielna/cofnij', [SiteController::class, 'cancelSelfAdmin'])->name('sites.self-admin-cancel');
    Route::post('witryny/{site}/paczka', [SiteController::class, 'package'])->middleware('throttle:10,1')->name('sites.package');
    Route::get('witryny/{site}/zestawienie', [SiteController::class, 'summary'])->name('sites.summary');
    Route::get('witryny/{site}/mail/{mailTemplate}', [MailTemplateController::class, 'compose'])->name('sites.mail');
    Route::resource('szablony-maili', MailTemplateController::class)
        ->except(['show'])
        ->parameters(['szablony-maili' => 'mailTemplate'])
        ->names('mail-templates');
    Route::post('witryny/{site}/token', [SiteController::class, 'token'])->name('sites.token');
    Route::post('witryny/{site}/uslugi', [SubscriptionController::class, 'store'])->name('subscriptions.store');
    Route::get('uslugi/{subscription}/edytuj', [SubscriptionController::class, 'edit'])->name('subscriptions.edit');
    Route::put('uslugi/{subscription}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
    Route::post('uslugi/{subscription}/zakoncz', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');

    Route::resource('uslugi-dodatkowe', ServiceController::class)
        ->parameters(['uslugi-dodatkowe' => 'service'])
        ->names('services');
    Route::post('uslugi-dodatkowe/{service}/sprawdz', [ServiceController::class, 'check'])->middleware('throttle:20,1')->name('services.check');
    Route::post('uslugi-dodatkowe/{service}/oplaty', [SubscriptionController::class, 'storeForService'])->name('subscriptions.store-service');

    Route::get('platnosci', [OrderController::class, 'index'])->name('orders.index');
    Route::get('platnosci/nowa', [OrderController::class, 'create'])->name('orders.create');
    Route::post('platnosci', [OrderController::class, 'store'])->name('orders.store');
    Route::get('platnosci/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('platnosci/{order}/oplacone', [OrderController::class, 'pay'])->name('orders.pay');
    Route::post('platnosci/{order}/wystaw-fakture', [OrderController::class, 'issueInvoice'])->name('orders.issue-invoice');
    Route::post('platnosci/{order}/ksef', [OrderController::class, 'sendToKsef'])->name('orders.ksef')->middleware('throttle:10,1');
    Route::post('platnosci/{order}/faktura', [OrderController::class, 'invoice'])->name('orders.invoice');
    Route::post('platnosci/{order}/anuluj', [OrderController::class, 'cancel'])->name('orders.cancel');

    Route::resource('cennik', ProductController::class)
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->parameters(['cennik' => 'product'])
        ->names('products');

    Route::get('ustawienia', SettingsController::class)->name('settings');
});
