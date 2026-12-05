<?php

namespace Tests\Feature;

use App\Hub\AdminLogin;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoAccessTest extends TestCase
{
    use RefreshDatabase;

    private function site(): array
    {
        $customer = Customer::create(['name' => 'Fundacja Piętrus', 'email' => 'biuro@example.org']);
        $site = Site::create(['customer_id' => $customer->id, 'name' => 'Piętrus demo', 'domain' => 'demo.example.org', 'hosting' => 'own', 'server' => 's89']);
        $token = $site->issueToken();

        return [$site, $token];
    }

    public function test_demo_access_is_saved_sent_to_cms_and_shown_in_summary(): void
    {
        [$site, $token] = $this->site();
        Product::where('code', 'hosting-s89')->update(['price_net' => 100000]);
        Subscription::create(['site_id' => $site->id, 'product_id' => Product::where('code', 'hosting-s89')->value('id'), 'starts_on' => today(), 'expires_on' => today()->addYear()]);

        // CMS zgłasza się z raportem (moduły z nazwami, stan strony demo).
        $report = [
            'app_url' => 'https://demo.example.org', 'cms_version' => '0.13', 'edition' => 'pro', 'template' => 'pietrus', 'site_name' => 'Fundacja Piętrus',
            'modules' => ['bip', 'contact'], 'module_names' => ['bip' => 'BIP', 'contact' => 'Formularz kontaktowy'], 'demo_gate' => true,
        ];
        $this->withToken($token)->postJson('/api/v1/sites/sync', ['report' => $report])->assertOk()->assertJsonPath('demo', null);

        Http::fake(['demo.example.org/wecms-hub/sync-now*' => Http::response(['ok' => true])]);
        $this->actingAs(User::factory()->create());
        $this->post(route('sites.demo', $site), ['demo_enabled' => '1', 'demo_login' => 'pietrus', 'demo_password' => 'tajne-haslo-1', 'demo_bar' => 'Wersja demo'])
            ->assertRedirect(route('sites.show', $site))->assertSessionHas('status', fn ($s) => str_contains($s, 'CMS pobrał zmianę'));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://demo.example.org/wecms-hub/sync-now?t='));

        $site->refresh();
        $this->assertSame('tajne-haslo-1', $site->demo_password);
        $this->assertTrue(password_verify('tajne-haslo-1', $site->demo_password_hash));
        $this->assertNotSame('tajne-haslo-1', \DB::table('sites')->where('id', $site->id)->value('demo_password'));

        $demo = $this->withToken($token)->postJson('/api/v1/sites/sync', ['report' => $report])->assertOk()->json('demo');
        $this->assertSame(['enabled' => true, 'login' => 'pietrus'], ['enabled' => $demo['enabled'], 'login' => $demo['login']]);
        $this->assertTrue(password_verify('tajne-haslo-1', $demo['password_hash']));
        $this->assertSame('Wersja demo', $demo['bar']);

        // Puste hasło = bez zmiany; wyłączenie logowania.
        $this->post(route('sites.demo', $site), ['demo_login' => 'pietrus', 'demo_password' => ''])->assertRedirect();
        $this->assertFalse($site->fresh()->demo_enabled);
        $this->assertSame('tajne-haslo-1', $site->fresh()->demo_password);
        $this->assertSame('', $this->withToken($token)->postJson('/api/v1/sites/sync', ['report' => $report])->json('demo.bar'));

        $this->get(route('sites.show', $site))->assertOk()->assertSee('Wersja demo')->assertSee('Zestawienie');
        $this->get(route('sites.summary', $site))->assertOk()
            ->assertSee('Formularz kontaktowy')->assertSee('pietrus')->assertSee('tajne-haslo-1')->assertSee('Rocznie brutto')->assertSee('230,00', false);
        $this->get(route('sites.summary', [$site, 'ceny' => 0, 'dostep' => 0]))->assertOk()
            ->assertDontSee('tajne-haslo-1')->assertDontSee('Rocznie brutto')->assertSee('Z cenami');
    }

    public function test_sync_link_is_signed_for_the_site(): void
    {
        [$site, $token] = $this->site();
        $url = AdminLogin::syncUrl($site);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        [$body, $sig] = explode('.', $q['t']);
        $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $body, hash('sha256', $token), true)), '+/', '-_'), '='), $sig);
        $this->assertSame('sync', json_decode(base64_decode(strtr($body, '-_', '+/')), true)['act']);
    }
}
