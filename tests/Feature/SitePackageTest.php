<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class SitePackageTest extends TestCase
{
    use RefreshDatabase;

    private string $keyPath;

    private string $basePath;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keyPath = tempnam(sys_get_temp_dir(), 'lic');
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
        file_put_contents($this->keyPath, $pem);

        $this->basePath = sys_get_temp_dir().'/wecms-base-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($this->basePath, ZipArchive::CREATE);
        $zip->addFromString('wecms/artisan', '<?php');
        $zip->addFromString('wecms/.env.example', "APP_NAME=Laravel\nAPP_URL=http://localhost\nAPP_KEY=\nSESSION_DRIVER=database\n");
        $zip->setArchiveComment('weCMS 0.13 (abc1234)');
        $zip->close();

        config(['licensing.private_key_path' => $this->keyPath, 'licensing.package_path' => $this->basePath]);

        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'Klient', 'email' => 'klient@example.org']);
        $this->site = Site::create(['customer_id' => $customer->id, 'name' => 'Klient', 'domain' => 'klient.pl', 'hosting' => 'own', 'server' => 's89']);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        @unlink($this->basePath);

        parent::tearDown();
    }

    private function issueKey(): License
    {
        $this->post(route('licenses.store'), [
            'customer_id' => $this->site->customer_id,
            'domain' => 'klient.pl',
            'edition' => 'premium',
            'expires_on' => today()->addYear()->toDateString(),
        ])->assertRedirect();

        return License::latest('id')->firstOrFail();
    }

    public function test_package_contains_env_with_key_and_instructions(): void
    {
        $license = $this->issueKey();

        $response = $this->post(route('sites.package', $this->site))->assertOk();
        $this->assertStringContainsString('wecms-klient.pl-', $response->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $env = $zip->getFromName('wecms/.env');
        $this->assertStringContainsString('LICENSE_KEY='.$license->license_key, $env);
        $this->assertStringContainsString('APP_URL=https://klient.pl', $env);
        $this->assertStringContainsString('SESSION_DRIVER=file', $env);
        $this->assertStringContainsString('LICENSE_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----', $env);
        $this->assertSame('', $zip->getFromName('wecms/database/database.sqlite'));
        $this->assertStringContainsString('https://klient.pl/install', $zip->getFromName('wecms/INSTRUKCJA-INSTALACJI.txt'));
        $zip->close();
    }

    public function test_package_without_key_is_free_edition(): void
    {
        $response = $this->post(route('sites.package', $this->site))->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString("LICENSE_KEY=\n", $zip->getFromName('wecms/.env'));
        $this->assertStringContainsString('bezpłatna', $zip->getFromName('wecms/INSTRUKCJA-INSTALACJI.txt'));
        $zip->close();
    }

    public function test_missing_base_package_shows_message(): void
    {
        config(['licensing.package_path' => '/nie/ma/takiej.zip']);

        $this->from(route('sites.show', $this->site))->post(route('sites.package', $this->site))
            ->assertRedirect(route('sites.show', $this->site))->assertSessionHas('error');
    }

    public function test_site_page_lists_keys_and_package(): void
    {
        $this->issueKey();

        $this->get(route('sites.show', $this->site))->assertOk()
            ->assertSee('Wydaj paczkę')->assertSee('weCMS 0.13 (abc1234)')
            ->assertSee('Usuń klucz')->assertSee('Usuń witrynę');
    }

    public function test_delete_key(): void
    {
        $license = $this->issueKey();

        $this->delete(route('licenses.destroy', $license), ['site' => $this->site->id])
            ->assertRedirect(route('sites.show', $this->site));
        $this->assertModelMissing($license);
    }

    public function test_delete_site_requires_matching_domain(): void
    {
        $this->delete(route('sites.destroy', $this->site), ['confirm_domain' => 'inna.pl'])->assertSessionHasErrors('confirm_domain');
        $this->assertModelExists($this->site);

        $this->delete(route('sites.destroy', $this->site), ['confirm_domain' => 'Klient.pl'])->assertRedirect(route('sites.index'));
        $this->assertModelMissing($this->site);
    }
}
