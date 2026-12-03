<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_can_be_entered_net_or_gross_and_both_are_shown(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::where('code', 'hosting-s89')->firstOrFail();
        $base = ['name' => $product->name, 'code' => $product->code, 'type' => $product->type, 'period' => 'year', 'vat_rate' => 23, 'active' => 1];

        $this->put(route('products.update', $product), $base + ['price' => '200,00', 'price_kind' => 'net'])->assertRedirect();
        $this->assertSame([20000, 24600], [$product->fresh()->price_net, $product->fresh()->priceGross()]);

        $this->put(route('products.update', $product), $base + ['price' => '246,00', 'price_kind' => 'gross'])->assertRedirect();
        $this->assertSame(20000, $product->fresh()->price_net);

        $this->put(route('products.update', $product), $base + ['price' => '100', 'price_kind' => 'gross'])->assertRedirect();
        $this->assertSame(8130, $product->fresh()->price_net);

        $this->put(route('products.update', $product), $base + ['price' => '100', 'price_kind' => 'gross', 'vat_rate' => 0])->assertRedirect();
        $this->assertSame(10000, $product->fresh()->priceGross());

        $this->put(route('products.update', $product), $base + ['price' => '200', 'price_kind' => 'brutto'])->assertSessionHasErrors('price_kind');

        $this->put(route('products.update', $product), $base + ['price' => '200,00']);
        $this->get(route('products.index'))->assertOk()->assertSee('Brutto')->assertSee("246,00\u{00A0}zł", false)->assertSee("200,00\u{00A0}zł", false);
        $this->get(route('products.edit', $product))->assertOk()->assertSee('Cenę wpisuję jako')->assertSee("brutto 246,00\u{00A0}zł", false);
    }

    public function test_site_page_shows_net_and_gross_of_services(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = \App\Models\Customer::create(['name' => 'Klient']);
        $site = \App\Models\Site::create(['customer_id' => $customer->id, 'name' => 'Strona', 'domain' => 'strona.pl', 'hosting' => 'own']);
        $product = Product::where('code', 'hosting-s89')->firstOrFail();
        $product->update(['price_net' => 20000, 'vat_rate' => 23]);
        $site->subscriptions()->create(['product_id' => $product->id, 'starts_on' => today(), 'expires_on' => today()->addYear()]);
        $site->subscriptions()->create(['product_id' => $product->id, 'starts_on' => today(), 'price_net' => 10000]);

        $this->get(route('sites.show', $site))->assertOk()
            ->assertSee("246,00\u{00A0}zł", false)->assertSee("123,00\u{00A0}zł", false)->assertSee('VAT 23%')
            ->assertSee("200,00\u{00A0}zł netto / 246,00\u{00A0}zł brutto / rok", false);
    }

    public function test_individual_service_price_can_be_entered_gross(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = \App\Models\Customer::create(['name' => 'Klient']);
        $site = \App\Models\Site::create(['customer_id' => $customer->id, 'name' => 'Strona', 'domain' => 'strona.pl', 'hosting' => 'own']);
        $product = Product::where('code', 'hosting-s89')->firstOrFail();
        $product->update(['price_net' => 20000, 'vat_rate' => 23]);

        $this->get(route('sites.show', $site))->assertOk()->assertSee('data-vat="23"', false)->assertSee('Cena indywidualna (zł)');
        $this->post(route('subscriptions.store', $site), ['product_id' => $product->id, 'starts_on' => today()->toDateString(), 'price' => '123,00', 'price_kind' => 'gross'])->assertRedirect();
        $sub = $site->subscriptions()->firstOrFail();
        $this->assertSame([10000, 12300], [$sub->price_net, $sub->unitGross()]);

        $this->get(route('subscriptions.edit', $sub))->assertOk()->assertSee('name="price_kind"', false)->assertSee('data-vat="23"', false);
        $this->put(route('subscriptions.update', $sub), ['starts_on' => today()->toDateString(), 'price' => '150', 'price_kind' => 'net'])->assertRedirect();
        $this->assertSame(15000, $sub->fresh()->price_net);
        $this->put(route('subscriptions.update', $sub), ['starts_on' => today()->toDateString(), 'price' => '', 'price_kind' => 'gross'])->assertRedirect();
        $this->assertNull($sub->fresh()->price_net);
    }
}
