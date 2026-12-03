<?php

namespace Tests\Feature;

use App\Models\AdminToken;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminApiTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return '/api/'.config('admin_api.prefix').'/v1/'.$path;
    }

    public function test_without_token_api_is_invisible(): void
    {
        $this->getJson($this->url('stats'))->assertNotFound();
        $this->withToken('wca_zly')->getJson($this->url('sites'))->assertNotFound();

        [$t, $plain] = AdminToken::issue('test');
        $t->forceFill(['revoked_at' => now()])->save();
        $this->withToken($plain)->getJson($this->url('stats'))->assertNotFound();
    }

    public function test_full_management_flow(): void
    {
        [, $plain] = AdminToken::issue('Mac');
        $api = fn () => $this->withToken($plain);

        $api()->getJson($this->url('stats'))->assertOk()->assertJsonPath('sites', 0);

        $customer = $api()->postJson($this->url('customers'), ['name' => 'Fundacja API', 'email' => 'f@example.org'])->assertCreated()->json();
        $site = $api()->postJson($this->url('sites'), ['customer_id' => $customer['id'], 'name' => 'Strona', 'domain' => 'https://www.api.example.org', 'server' => 's89', 'issue_token' => true])
            ->assertCreated()->assertJsonPath('domain', 'api.example.org')->json();
        $this->assertStringStartsWith('wch_', $site['api_token']);

        $api()->patchJson($this->url('products/wecms-pro'), ['price' => '2000,00'])->assertOk()->assertJsonPath('price_net', 200000);

        $sub = $api()->postJson($this->url('subscriptions'), ['site_id' => $site['id'], 'product' => 'donations-pro', 'expires_on' => '2027-12-31'])
            ->assertCreated()->json();
        $this->assertStringStartsWith('DONATIONS-', $sub['module_key']);

        $order = $api()->postJson($this->url('orders'), ['site_id' => $site['id'], 'products' => ['wecms-pro']])
            ->assertCreated()->assertJsonPath('total_gross', 246000)->json();
        $api()->postJson($this->url('orders/'.$order['id'].'/pay'), ['method' => 'transfer', 'invoice_number' => 'FV 1/12/2026'])
            ->assertOk()->assertJsonPath('status', 'paid');

        $site = $api()->getJson($this->url('sites/'.$site['id']))->assertOk()->json();
        $this->assertCount(2, $site['subscriptions']);
        $licenseId = collect($site['subscriptions'])->firstWhere('product.code', 'wecms-pro')['license_id'];
        $api()->getJson($this->url('licenses/'.$licenseId))->assertOk()->assertJsonPath('domain', 'api.example.org')
            ->assertJsonStructure(['license_key']);

        $api()->postJson($this->url('subscriptions/'.$sub['id'].'/cancel'))->assertOk();
        $api()->getJson($this->url('subscriptions?status=cancelled'))->assertOk()->assertJsonCount(1);
        $api()->deleteJson($this->url('customers/'.$customer['id']))->assertStatus(409);
        $api()->getJson($this->url('activities'))->assertOk()->assertJsonFragment(['description' => '[API: Mac] Dodano klienta Fundacja API.']);
        $api()->postJson($this->url('renewals/run'), ['dry_run' => true])->assertOk();

        $this->assertSame(1, Order::where('status', 'paid')->count());
        $this->assertNotNull(AdminToken::first()->last_used_at);
    }

    public function test_token_command(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tok');
        $this->artisan('hub:admin-token', ['name' => 'Mac', '--file' => $file])->assertSuccessful();
        $this->assertNotNull(AdminToken::findActive(trim(file_get_contents($file))));
        @unlink($file);
    }
}
