<?php

namespace Tests\Feature;

use App\Hub\Invoicing;
use App\Hub\Ksef\InvoiceXml;
use App\Hub\Ksef\Ksef;
use App\Hub\OrderService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KsefTest extends TestCase
{
    use RefreshDatabase;

    private string $licenseKey;

    private $mfKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->licenseKey = tempnam(sys_get_temp_dir(), 'lic');
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
        file_put_contents($this->licenseKey, $pem);
        config([
            'licensing.private_key_path' => $this->licenseKey,
            'hub.seller' => ['name' => 'Fundacja FEER', 'address' => 'ul. Testowa 1, 00-001 Warszawa', 'nip' => '526-104-08-28', 'place' => 'Warszawa', 'vat_note' => ''],
            'hub.ksef' => ['enabled' => true, 'env' => 'test', 'token' => 'ksef-token-test', 'timeout' => 5],
        ]);
        Product::query()->update(['price_net' => 100000]);
        $this->mfKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    protected function tearDown(): void
    {
        @unlink($this->licenseKey);
        parent::tearDown();
    }

    private function paidOrder(array $codes = ['hosting-s89']): Order
    {
        $customer = Customer::create(['name' => 'Stowarzyszenie „Test” & Co', 'email' => 'biuro@example.org', 'nip' => '7010002137', 'address' => "ul. Długa 5\n31-000 Kraków"]);
        $site = Site::create(['customer_id' => $customer->id, 'name' => 'Strona', 'domain' => 'test.example.org', 'hosting' => 'own']);
        $order = app(OrderService::class)->create($site, Product::whereIn('code', $codes)->get()->all());
        config(['hub.ksef.enabled' => false]);
        app(OrderService::class)->markPaid($order, 'transfer');
        config(['hub.ksef.enabled' => true]);

        return $order->fresh();
    }

    private function assertValidFa3(string $xml): void
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);
        libxml_use_internal_errors(true);
        $valid = $doc->schemaValidate(resource_path('ksef/fa3.xsd'));
        $errors = array_map(fn ($e) => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        $this->assertTrue($valid, "XML niezgodny z FA(3):\n".implode("\n", $errors));
    }

    public function test_invoice_xml_matches_fa3_schema(): void
    {
        $order = $this->paidOrder(['hosting-s89', 'support']);
        $xml = InvoiceXml::build($order, now());
        $this->assertValidFa3($xml);
        $this->assertStringContainsString('<P_2>FSP/CMS/1/'.now()->year.'</P_2>', $xml);
        $this->assertStringContainsString('<NIP>5261040828</NIP>', $xml);
        $this->assertStringContainsString('<P_15>2460.00</P_15>', $xml);
        $this->assertStringContainsString('<Zaplacono>1</Zaplacono>', $xml);

        // Zwolnienie z VAT (stawka 0) i nabywca bez NIP.
        config(['hub.seller.vat_note' => 'Zwolnienie podmiotowe, art. 113 ust. 1 ustawy o VAT']);
        $order->items()->update(['vat_rate' => 0]);
        $order->customer->update(['nip' => null, 'address' => null]);
        $order->forceFill(['total_gross' => $order->total_net])->save();
        $xml = InvoiceXml::build($order->fresh(), now());
        $this->assertValidFa3($xml);
        $this->assertStringContainsString('<P_12>zw</P_12>', $xml);
        $this->assertStringContainsString('<BrakID>1</BrakID>', $xml);
        $this->assertStringContainsString('<P_19A>Zwolnienie podmiotowe', $xml);
    }

    public function test_send_to_ksef_and_show_qr(): void
    {
        $order = $this->paidOrder();
        $this->assertNull($order->ksef_status);

        $der = $this->mfCertificate();
        $sentInvoice = null;
        Http::fake([
            '*/security/public-key-certificates' => Http::response([
                ['certificate' => $der, 'publicKeyId' => null, 'usage' => ['KsefTokenEncryption'], 'validFrom' => now()->subDay()->toIso8601String(), 'validTo' => now()->addYear()->toIso8601String()],
                ['certificate' => $der, 'publicKeyId' => null, 'usage' => ['SymmetricKeyEncryption'], 'validFrom' => now()->subDay()->toIso8601String(), 'validTo' => now()->addYear()->toIso8601String()],
            ]),
            '*/auth/challenge' => Http::response(['challenge' => '20261203-CR-1', 'timestamp' => now()->toIso8601String(), 'timestampMs' => 1764780000000, 'clientIp' => '1.2.3.4']),
            '*/auth/ksef-token' => Http::response(['referenceNumber' => 'AUTH-1', 'authenticationToken' => ['token' => 'tmp', 'validUntil' => now()->addMinutes(5)->toIso8601String()]], 202),
            '*/auth/AUTH-1' => Http::response(['status' => ['code' => 200, 'description' => 'OK']]),
            '*/auth/token/redeem' => Http::response(['accessToken' => ['token' => 'ACCESS', 'validUntil' => now()->addMinutes(15)->toIso8601String()], 'refreshToken' => ['token' => 'R', 'validUntil' => now()->addDay()->toIso8601String()]]),
            '*/sessions/online' => Http::response(['referenceNumber' => 'SES-1', 'validUntil' => now()->addHours(12)->toIso8601String()], 201),
            '*/sessions/online/SES-1/invoices' => function (Request $r) use (&$sentInvoice) {
                $sentInvoice = $r->data();

                return Http::response(['referenceNumber' => 'INV-1'], 202);
            },
            '*/sessions/online/SES-1/close' => Http::response([], 204),
            '*/sessions/SES-1/invoices/INV-1' => Http::response(['status' => ['code' => 200, 'description' => 'Sukces'], 'ksefNumber' => '5261040828-20261203-0100A0B1C2D3-E4']),
        ]);

        Ksef::send($order);
        $order->refresh();

        $this->assertSame('accepted', $order->ksef_status);
        $this->assertSame('5261040828-20261203-0100A0B1C2D3-E4', $order->ksef_number);
        $this->assertValidFa3($order->ksef_xml);

        // Token zaszyfrowany kluczem MF: token|timestampMs.
        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/auth/ksef-token')) {
                return false;
            }
            openssl_private_decrypt(base64_decode($r['encryptedToken']), $plain, $this->mfKey, OPENSSL_PKCS1_OAEP_PADDING, 'sha256');

            return $plain === 'ksef-token-test|1764780000000' && $r['contextIdentifier'] === ['type' => 'Nip', 'value' => '5261040828'];
        });
        // Faktura: skrót zgadza się z zapisanym XML, a treść odszyfrowuje się kluczem sesji.
        $this->assertSame(base64_encode(hash('sha256', $order->ksef_xml, true)), $sentInvoice['invoiceHash']);
        $this->assertSame(strlen($order->ksef_xml), $sentInvoice['invoiceSize']);

        $url = Ksef::verificationUrl($order);
        $this->assertStringStartsWith('https://qr-test.ksef.mf.gov.pl/invoice/5261040828/'.now()->format('d-m-Y').'/', $url);

        $this->get(route('pay.document', [$order->pay_token, 'faktura']))->assertOk()
            ->assertSee('<svg', false)->assertSee('5261040828-20261203-0100A0B1C2D3-E4')->assertSee('środowisko testowe');

        $this->actingAs(User::factory()->create());
        $this->get(route('orders.show', $order))->assertOk()->assertSee('przyjęta w KSeF');
    }

    public function test_network_error_queues_invoice_for_retry(): void
    {
        $order = $this->paidOrder();
        Http::fake(['*' => Http::response(['title' => 'Service Unavailable'], 503)]);

        Invoicing::issue($order); // już ma fakturę — nic nie robi
        $this->expectException(\RuntimeException::class);
        try {
            Ksef::send($order);
        } finally {
            $this->assertSame('queued', $order->fresh()->ksef_status);
            $this->assertStringContainsString('503', $order->fresh()->ksef_error);
            $this->artisan('hub:ksef')->assertSuccessful();
        }
    }

    /** Samopodpisany certyfikat z kluczem „MF” (base64 DER), jak w /security/public-key-certificates. */
    private function mfCertificate(): string
    {
        $csr = openssl_csr_new(['commonName' => 'KSeF test'], $this->mfKey, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $this->mfKey, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($cert, $pem);

        return preg_replace('/-----[^-]+-----|\s/', '', $pem);
    }
}
