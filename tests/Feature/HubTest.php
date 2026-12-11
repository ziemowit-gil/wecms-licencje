<?php

namespace Tests\Feature;

use App\Hub\OrderService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubTest extends TestCase
{
    use RefreshDatabase;

    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keyPath = tempnam(sys_get_temp_dir(), 'lic');
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
        file_put_contents($this->keyPath, $pem);
        config(['licensing.private_key_path' => $this->keyPath]);
        Product::query()->update(['price_net' => 100000]);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        parent::tearDown();
    }

    private function site(): Site
    {
        $customer = Customer::create(['name' => 'Fundacja Testowa', 'email' => 'fundacja@example.org']);

        return Site::create(['customer_id' => $customer->id, 'name' => 'Strona', 'domain' => 'fundacja.example.org', 'hosting' => 'own', 'server' => 's89']);
    }

    public function test_panel_pages_render(): void
    {
        $this->actingAs(User::factory()->create());
        $site = $this->site();
        Subscription::create(['site_id' => $site->id, 'product_id' => Product::where('code', 'donations-pro')->value('id'), 'starts_on' => today(), 'expires_on' => today()->addDays(10)]);
        $order = app(OrderService::class)->create($site, [Product::where('code', 'hosting-s89')->first()]);

        $this->get(route('dashboard'))->assertOk()->assertSee('Usługi do odnowienia')->assertSee($order->number);
        $this->get(route('sites.index'))->assertOk()->assertSee('fundacja.example.org');
        $this->get(route('sites.show', $site))->assertOk()->assertSee('Darowizny i zbiórki — plan pro');
        $this->get(route('orders.index'))->assertOk();
        $this->get(route('orders.show', $order))->assertOk()->assertSee("1\u{00A0}230,00");
        $this->get(route('orders.create', ['site' => $site->id]))->assertOk();
        $this->get(route('products.index'))->assertOk();
        $this->get(route('customers.show', $site->customer))->assertOk();
        $this->get($order->payUrl())->assertOk()->assertSee($order->number);
    }

    public function test_site_crud_and_token(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'K']);
        $this->post(route('sites.store'), ['customer_id' => $customer->id, 'name' => 'KNC', 'domain' => 'https://www.KNC.org.pl/', 'hosting' => 'own', 'server' => 's89'])->assertRedirect();
        $site = Site::firstOrFail();
        $this->assertSame('knc.org.pl', $site->domain);

        $this->post(route('sites.token', $site))->assertSessionHas('new_token');
        $this->assertNotNull($site->fresh()->api_token_hash);
    }

    public function test_bip_enabled_checkbox_reaches_cms_snapshot(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'K']);
        $this->post(route('sites.store'), ['customer_id' => $customer->id, 'name' => 'P', 'domain' => 'pietrus.org.pl', 'hosting' => 'own'])->assertRedirect();
        $site = Site::firstOrFail();
        $this->assertFalse($site->bip_enabled);
        $this->get(route('sites.edit', $site))->assertOk()->assertSee('Uruchom BIP podmiotu');

        $this->post(route('sites.token', $site));
        $token = session('new_token');
        $this->withToken($token)->postJson(route('api.sites.sync'))->assertJsonPath('features.bip', false);

        $this->put(route('sites.update', $site), ['customer_id' => $customer->id, 'name' => 'P', 'domain' => 'pietrus.org.pl', 'hosting' => 'own', 'bip_enabled' => '1'])->assertRedirect();
        $this->assertTrue($site->fresh()->bip_enabled);
        $this->withToken($token)->postJson(route('api.sites.sync'))->assertJsonPath('features.bip', true);
    }

    public function test_cms_sync_order_and_payment_flow(): void
    {
        $site = $this->site();
        $token = $site->issueToken();

        $this->postJson(route('api.sites.sync'), [])->assertStatus(401);

        $snap = $this->withToken($token)->postJson(route('api.sites.sync'), ['report' => ['cms_version' => '0.13', 'modules' => ['donations', 'bip']]])
            ->assertOk()->assertJsonPath('site.domain', 'fundacja.example.org')->json();
        $this->assertNull($snap['license']);
        $this->assertSame(['donations', 'bip'], $site->fresh()->last_report['modules']);
        $this->assertContains('wecms-pro', array_column($snap['catalog'], 'code'));

        // Zakup wersji płatnej z CMS → płatność → klucz WCMS w synchronizacji.
        $res = $this->withToken($token)->postJson(route('api.orders.store'), ['product' => 'wecms-pro'])->assertCreated();
        $again = $this->withToken($token)->postJson(route('api.orders.store'), ['product' => 'wecms-pro'])->assertOk();
        $this->assertSame($res->json('number'), $again->json('number'));

        $order = Order::where('number', $res->json('number'))->firstOrFail();
        $this->assertSame('cms', $order->source);
        app(OrderService::class)->markPaid($order, 'transfer');

        $snap = $this->withToken($token)->postJson(route('api.sites.sync'))->assertOk()->json();
        $this->assertStringStartsWith('WCMS-', $snap['license']['key']);
        $this->assertSame(today()->addYear()->toDateString(), $snap['license']['expires_on']);

        // Odnowienie z CMS przedłuża usługę i wystawia nowy klucz (stary zastąpiony).
        $sub = Subscription::where('site_id', $site->id)->firstOrFail();
        $res = $this->withToken($token)->postJson(route('api.orders.store'), ['subscription' => $sub->id])->assertCreated();
        app(OrderService::class)->markPaid(Order::where('number', $res->json('number'))->first(), 'p24');
        $this->assertSame(today()->addYears(2)->toDateString(), $sub->fresh()->expires_on->toDateString());
        $this->assertNotNull($sub->fresh()->license->isCurrent());
        $this->postJson(route('api.licenses.check'), ['key' => $snap['license']['key'], 'domain' => 'fundacja.example.org'])
            ->assertJsonPath('reason', 'replaced');
    }

    public function test_module_license_check_for_donations(): void
    {
        $site = $this->site();
        $sub = Subscription::create(['site_id' => $site->id, 'product_id' => Product::where('code', 'donations-pro')->value('id'), 'starts_on' => today(), 'expires_on' => today()->addYear()]);
        $this->assertStringStartsWith('DONATIONS-', $sub->module_key);

        $url = route('api.modules.check', 'donations');
        $this->postJson($url, ['key' => $sub->module_key, 'host' => 'fundacja.example.org', 'module' => 'donations'])
            ->assertJson(['valid' => true, 'plan' => 'pro', 'expires_at' => today()->addYear()->toDateString()]);
        $this->postJson($url, ['key' => $sub->module_key, 'host' => 'www.fundacja.example.org'])->assertJson(['valid' => true]);
        $this->postJson($url, ['key' => $sub->module_key, 'host' => 'inna.pl'])->assertJson(['valid' => false]);
        $this->postJson(route('api.modules.check', 'newsletter'), ['key' => $sub->module_key])->assertJson(['valid' => false]);

        $token = $site->issueToken();
        $this->withToken($token)->postJson(route('api.sites.sync'))->assertJsonPath('module_keys.donations', $sub->module_key);

        $sub->forceFill(['expires_on' => today()->subDay()])->save();
        $this->postJson($url, ['key' => $sub->module_key, 'host' => 'fundacja.example.org'])->assertJson(['valid' => false]);
    }

    public function test_renewals_command_creates_one_order_per_site(): void
    {
        $site = $this->site();
        foreach (['donations-pro', 'hosting-s89'] as $code) {
            Subscription::create(['site_id' => $site->id, 'product_id' => Product::where('code', $code)->value('id'), 'starts_on' => today()->subYear(), 'expires_on' => today()->addDays(5)]);
        }

        $this->artisan('hub:renewals')->assertSuccessful();
        $this->artisan('hub:renewals')->assertSuccessful();

        $this->assertSame(1, Order::count());
        $order = Order::with('items')->first();
        $this->assertSame('auto', $order->source);
        $this->assertCount(2, $order->items);
        $this->assertSame(246000, $order->total_gross);

        app(OrderService::class)->markPaid($order, 'transfer');
        $this->assertSame(today()->addDays(5)->addYear()->toDateString(), Subscription::first()->expires_on->toDateString());
    }

    public function test_p24_notification_marks_order_paid(): void
    {
        config(['hub.p24' => ['merchant_id' => '1000', 'pos_id' => '1000', 'crc' => 'abc', 'api_key' => 'k', 'sandbox' => true]]);
        \Illuminate\Support\Facades\Http::fake([
            'sandbox.przelewy24.pl/api/v1/transaction/register' => \Illuminate\Support\Facades\Http::response(['data' => ['token' => 'TOK']]),
            'sandbox.przelewy24.pl/api/v1/transaction/verify' => \Illuminate\Support\Facades\Http::response(['data' => ['status' => 'success']]),
        ]);
        $site = $this->site();
        $order = app(OrderService::class)->create($site, [Product::where('code', 'hosting-s89')->first()], 'cms');

        $this->post(route('pay.online', $order->pay_token))->assertRedirect('https://sandbox.przelewy24.pl/trnRequest/TOK');
        $order->refresh();

        $n = ['merchantId' => 1000, 'posId' => 1000, 'sessionId' => $order->p24_session_id, 'amount' => $order->total_gross, 'originAmount' => $order->total_gross,
            'currency' => 'PLN', 'orderId' => 555, 'methodId' => 25, 'statement' => 'x'];
        $n['sign'] = hash('sha384', json_encode($n + ['crc' => 'abc'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->postJson(route('api.p24.notify'), ['sign' => 'zly'] + $n)->assertStatus(400);
        $this->postJson(route('api.p24.notify'), $n)->assertOk();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(1, Subscription::where('site_id', $site->id)->count());
    }

    public function test_admin_login_link_is_signed_with_site_token_hash(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));
        $site = $this->site();
        $this->post(route('sites.admin-login', $site))->assertSessionHas('error');

        $token = $site->issueToken();
        $response = $this->post(route('sites.admin-login', $site));
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://fundacja.example.org/wecms-hub/sso?t=', $location);

        [$body, $sig] = explode('.', substr($location, strpos($location, '?t=') + 3));
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, hash('sha256', $token), true)), '+/', '-_'), '=');
        $this->assertSame($expected, $sig);
        $payload = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame('fundacja.example.org', $payload['aud']);
        $this->assertSame('admin@example.org', $payload['email']);
        $this->assertLessThanOrEqual(time() + 60, $payload['exp']);
    }

    public function test_public_free_token_page(): void
    {
        $this->get(route('free-token.show'))->assertOk()->assertSee('Wygeneruj token');
        $this->post(route('free-token.store'), ['organization' => 'Stowarzyszenie', 'email' => 'biuro@example.org', 'domain' => 'zly adres', 'consent' => '1'])
            ->assertSessionHasErrors('domain');

        $response = $this->post(route('free-token.store'), ['organization' => 'Stowarzyszenie', 'email' => 'biuro@example.org', 'domain' => 'https://www.stow.example.org/', 'consent' => '1']);
        $response->assertRedirect(route('free-token.show'));
        $token = session('free_token');
        $this->assertMatchesRegularExpression('/^wch_[A-Za-z0-9]{40}$/', $token);
        $site = Site::where('domain', 'stow.example.org')->firstOrFail();
        $this->assertSame($site->id, Site::findByToken($token)?->id);
        $this->assertSame('client', $site->hosting);

        $this->post(route('free-token.store'), ['organization' => 'Ktoś', 'email' => 'x@example.org', 'domain' => 'stow.example.org', 'consent' => '1'])
            ->assertSessionHasErrors('domain');
        $this->post(route('free-token.store'), ['organization' => 'Bot', 'email' => 'b@example.org', 'domain' => 'bot.example.org', 'consent' => '1', 'website' => 'x']);
        $this->assertFalse(Site::where('domain', 'bot.example.org')->exists());

        config(['hub.public_tokens' => false]);
        $this->get(route('free-token.show'))->assertNotFound();
    }

    public function test_site_health_issues_and_attention_list(): void
    {
        $this->actingAs(User::factory()->create());
        $site = $this->site();
        $site->issueToken();
        $site->forceFill(['last_seen_at' => now()->subDays(5), 'last_report' => ['cms_version' => '0.12.0', 'php' => '8.2.10'],
            'health' => ['http' => 500, 'ms' => 120, 'ssl_expires_at' => now()->addDays(3)->toAtomString(), 'error' => null], 'health_checked_at' => now()])->save();
        $other = Site::create(['customer_id' => $site->customer_id, 'name' => 'Druga', 'domain' => 'druga.example.org', 'hosting' => 'own']);
        $other->forceFill(['last_report' => ['cms_version' => '0.13.2']])->save();
        \App\Hub\SiteHealth::forgetLatest();

        $texts = collect($site->fresh()->issues())->pluck('text')->implode(' | ');
        $this->assertStringContainsString('nie zgłasza się', $texts);
        $this->assertStringContainsString('0.12.0 (najnowsza 0.13.2)', $texts);
        $this->assertStringContainsString('Stare PHP 8.2.10', $texts);
        $this->assertStringContainsString('błędem 500', $texts);
        $this->assertStringContainsString('Certyfikat SSL wygasa', $texts);

        $this->get(route('dashboard'))->assertOk()->assertSee('Wymaga uwagi')->assertSee('błędem 500');
        $this->get(route('sites.show', $site))->assertOk()->assertSee('Połączenie i stan instalacji')->assertSee('Najważniejsze', false);
        $this->get(route('sites.index'))->assertOk()->assertSee('uwag');
    }

    public function test_helpdesk_sync_matches_customers(): void
    {
        config(['hub.helpdesk.url' => 'https://helpdesk.test', 'hub.helpdesk.token' => str_repeat('a', 48)]);
        \Illuminate\Support\Facades\Http::fake(['helpdesk.test/*' => \Illuminate\Support\Facades\Http::response(['organizations' => [
            ['id' => 1, 'code' => 'K-01', 'name' => 'Kreatywni', 'nip' => null, 'email' => null, 'website' => 'https://www.fundacja.example.org', 'url' => 'https://helpdesk.test/klienci/1',
                'open_count' => 2, 'tickets' => [['number' => 'FEER-K01-003', 'subject' => 'Nie działa formularz', 'status' => 'active', 'updated_at' => now()->toIso8601String(), 'url' => 'https://helpdesk.test/conversation/9']], 'emails' => []],
            ['id' => 2, 'code' => 'K-02', 'name' => 'Inna', 'nip' => '123-456-78-90', 'email' => 'inna@example.org', 'website' => null, 'url' => 'https://helpdesk.test/klienci/2', 'open_count' => 0, 'tickets' => [], 'emails' => []],
        ]])]);
        $site = $this->site();
        $byNip = Customer::create(['name' => 'Inna', 'nip' => '1234567890']);
        $none = Customer::create(['name' => 'Nikt', 'email' => 'nikt@example.org']);

        $r = \App\Hub\Helpdesk::sync();
        $this->assertSame(2, $r['matched']);
        $this->assertSame('K-01', $site->customer->fresh()->helpdesk_code);
        $this->assertSame(2, $site->customer->fresh()->openTickets());
        $this->assertSame('K-02', $byNip->fresh()->helpdesk_code);
        $this->assertNull($none->fresh()->helpdesk);

        $this->actingAs(User::factory()->create());
        $this->get(route('customers.show', $site->customer))->assertOk()->assertSee('FEER-K01-003')->assertSee('Nie działa formularz');
        $this->get(route('dashboard'))->assertOk()->assertSee('Otwarte zgłoszenia klientów');
    }

    public function test_invoices_local_and_documents(): void
    {
        config(['hub.seller' => ['name' => 'Fundacja FEER', 'address' => 'ul. Testowa 1, 00-001 Warszawa', 'nip' => '1111111111', 'place' => 'Warszawa', 'vat_note' => '']]);
        $site = $this->site();
        $site->customer->update(['address' => "ul. Długa 5\n31-000 Kraków", 'nip' => '2222222222']);
        $order = app(OrderService::class)->create($site, [Product::where('code', 'hosting-s89')->first()]);

        $this->get(route('pay.document', [$order->pay_token, 'proforma']))->assertOk()->assertSee('Faktura proforma')->assertSee('Fundacja FEER')->assertSee('31-000 Kraków');
        $this->get(route('pay.document', [$order->pay_token, 'faktura']))->assertNotFound();

        app(OrderService::class)->markPaid($order, 'transfer');
        $order->refresh();
        $this->assertSame('FSP/CMS/1/'.now()->year, $order->invoice_number);
        $this->get(route('pay.document', [$order->pay_token, 'faktura']))->assertOk()->assertSee('FSP/CMS/1/'.now()->year)->assertSee('Zapłacono');

        $second = app(OrderService::class)->create($site, [Product::where('code', 'support')->first()]);
        app(OrderService::class)->markPaid($second, 'transfer');
        $this->assertSame('FSP/CMS/2/'.now()->year, $second->fresh()->invoice_number);
        $this->assertSame(['ul. Długa 5', '31-000', 'Kraków'], \App\Hub\Invoicing::splitAddress("ul. Długa 5\n31-000 Kraków"));
    }

    public function test_invoice_in_fakturownia(): void
    {
        config(['hub.fakturownia' => ['domain' => 'feer', 'token' => 'tok']]);
        \Illuminate\Support\Facades\Http::fake(['feer.fakturownia.pl/*' => \Illuminate\Support\Facades\Http::response(['id' => 555, 'number' => 'FV 12/2026', 'view_url' => 'https://feer.fakturownia.pl/invoice/abc'], 201)]);
        $order = app(OrderService::class)->create($this->site(), [Product::where('code', 'hosting-s89')->first()]);
        app(OrderService::class)->markPaid($order, 'p24');
        $order->refresh();

        $this->assertSame('FV 12/2026', $order->invoice_number);
        $this->assertSame('555', $order->invoice_external_id);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['invoice']['payment_type'] === 'online' && $r['invoice']['positions'][0]['total_price_gross'] === '1230.00');
        $this->get(route('pay.document', [$order->pay_token, 'faktura']))->assertRedirect('https://feer.fakturownia.pl/invoice/abc');
    }
}
