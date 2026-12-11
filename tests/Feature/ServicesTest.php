<?php

namespace Tests\Feature;

use App\Hub\CustomerFilter;
use App\Hub\MailTemplates;
use App\Hub\OrderService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServicesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->customer = Customer::create(['name' => 'Kreatywni', 'email' => 'biuro@knc.example']);
        $this->product = Product::create(['code' => 'nextcloud', 'name' => 'Nextcloud na serwerze FEER', 'type' => 'hosting', 'period' => 'year', 'price_net' => 60000, 'vat_rate' => 23]);
    }

    private function service(array $attrs = []): Service
    {
        return Service::create($attrs + ['customer_id' => $this->customer->id, 'kind' => 'nextcloud', 'name' => 'Nextcloud Kreatywnych', 'url' => 'https://nc.knc.example', 'server' => 's89']);
    }

    public function test_panel_creates_service_with_fee_and_shows_it(): void
    {
        Http::fake(['nc.knc.example/status.php' => Http::response(['installed' => true, 'maintenance' => false, 'needsDbUpgrade' => false, 'versionstring' => '31.0.5']),
            'nc.knc.example/*' => Http::response('', 302)]);

        $this->post(route('services.store'), ['customer_id' => '', 'kind' => 'nextcloud', 'name' => '', 'url' => 'nc.knc.example'])
            ->assertSessionHasErrors(['customer_id', 'name', 'url']);

        $this->post(route('services.store'), ['customer_id' => $this->customer->id, 'kind' => 'nextcloud', 'name' => 'Nextcloud Kreatywnych',
            'url' => 'https://nc.knc.example', 'server' => 's89', 'path' => '~/nextcloud-knc', 'monitor' => '1'])->assertRedirect();
        $service = Service::firstOrFail();
        $this->assertSame('31.0.5', $service->health['nextcloud']['version']);
        $this->assertSame([], $service->issues());

        $this->post(route('subscriptions.store-service', $service), ['product_id' => $this->product->id, 'starts_on' => today()->toDateString(), 'price' => '500', 'price_kind' => 'net'])
            ->assertRedirect(route('services.show', $service));
        $sub = $service->subscriptions()->firstOrFail();
        $this->assertNull($sub->site_id);
        $this->assertSame(50000, $sub->price_net);
        $this->assertSame(today()->addYear()->toDateString(), $sub->expires_on->toDateString());

        $this->get(route('services.show', $service))->assertOk()->assertSee('Nextcloud Kreatywnych')->assertSee('31.0.5')->assertSee('Opłaty');
        $this->get(route('services.index', ['rodzaj' => 'nextcloud']))->assertOk()->assertSee('nc.knc.example')->assertSee('Działa');
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('Usługi dodatkowe')->assertSee('Nextcloud Kreatywnych');
        $this->get(route('subscriptions.edit', $sub))->assertOk()->assertSee('nc.knc.example');
        $this->put(route('subscriptions.update', $sub), ['starts_on' => today()->toDateString(), 'expires_on' => today()->addYear()->toDateString()])
            ->assertRedirect(route('services.show', $service));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_health_reports_nextcloud_problems(): void
    {
        Http::fake(['nc.knc.example/status.php' => Http::response(['installed' => true, 'maintenance' => true, 'needsDbUpgrade' => true, 'versionstring' => '30.0.1']),
            'nc.knc.example/*' => Http::response('', 503)]);
        $service = $this->service();

        $this->post(route('services.check', $service))->assertRedirect();
        $texts = collect($service->fresh()->issues())->pluck('text')->implode(' | ');
        $this->assertStringContainsString('błędem 503', $texts);
        $this->assertStringContainsString('trybie konserwacji', $texts);
        $this->assertStringContainsString('occ upgrade', $texts);
        $this->get(route('dashboard'))->assertOk()->assertSee('Nextcloud Kreatywnych')->assertSee('trybie konserwacji');

        $this->artisan('hub:check-sites')->expectsOutputToContain('Nextcloud 30.0.1')->assertSuccessful();
    }

    public function test_renewals_and_payment_extend_service_fee(): void
    {
        Mail::fake();
        config(['hub.notify_customers' => true]);
        $service = $this->service();
        $sub = Subscription::create(['service_id' => $service->id, 'product_id' => $this->product->id, 'starts_on' => today()->subYear(), 'expires_on' => today()->addDays(5)]);

        $this->artisan('hub:renewals')->expectsOutputToContain('Nextcloud Kreatywnych')->assertSuccessful();
        $this->artisan('hub:renewals')->assertSuccessful();

        $order = Order::with('items')->sole();
        $this->assertSame($service->id, $order->service_id);
        $this->assertNull($order->site_id);
        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame(73800, $order->total_gross);
        $this->assertNotNull($order->reminded_at);

        app(OrderService::class)->markPaid($order, 'transfer');
        $this->assertSame(today()->addDays(5)->addYear()->toDateString(), $sub->fresh()->expires_on->toDateString());

        $this->get(route('orders.show', $order))->assertOk()->assertSee('Usługa dodatkowa')->assertSee('nc.knc.example');
        $this->get(route('orders.index'))->assertOk()->assertSee('nc.knc.example');
    }

    public function test_manual_order_for_service_creates_fee_after_payment(): void
    {
        $service = $this->service();
        $this->get(route('orders.create', ['service' => $service->id]))->assertOk()->assertSee('Nowa płatność');

        $this->post(route('orders.store'), ['service_id' => $service->id, 'products' => [$this->product->id]])->assertRedirect();
        $order = Order::sole();
        app(OrderService::class)->markPaid($order, 'transfer');

        $sub = $service->subscriptions()->sole();
        $this->assertNull($sub->site_id);
        $this->assertSame(today()->addYear()->toDateString(), $sub->expires_on->toDateString());
    }

    public function test_customer_filter_ticket_assignment_and_mailing_field(): void
    {
        $service = $this->service();
        $other = Customer::create(['name' => 'Bez usług', 'email' => 'x@other.example']);
        $foreign = Service::create(['customer_id' => $other->id, 'kind' => 'mail', 'name' => 'Poczta', 'url' => 'https://poczta.other.example']);

        $this->assertSame(['Kreatywni'], (new CustomerFilter(['extra' => 'nextcloud']))->customers()->pluck('name')->all());
        $this->assertSame(['Bez usług', 'Kreatywni'], (new CustomerFilter(['extra' => 'any']))->customers()->orderBy('name')->pluck('name')->all());
        $this->assertSame([], (new CustomerFilter(['extra' => 'hosting']))->customers()->pluck('name')->all());
        $this->get(route('customers.index', ['extra' => 'nextcloud']))->assertOk()->assertSee('Kreatywni')->assertDontSee('Bez usług');

        $ticket = Ticket::create(['subject' => 'Nextcloud nie działa', 'status' => 'open', 'requester_email' => 'biuro@knc.example', 'customer_id' => $this->customer->id]);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Usługa dodatkowa');
        $this->post(route('tickets.assign', $ticket), ['customer_id' => $this->customer->id, 'service_id' => $foreign->id])->assertSessionHasErrors('service_id');
        $fee = Subscription::create(['service_id' => $service->id, 'product_id' => $this->product->id, 'starts_on' => today()]);
        $this->post(route('tickets.assign', $ticket), ['subscription_id' => $fee->id])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame([$this->customer->id, $service->id, null], [$ticket->customer_id, $ticket->service_id, $ticket->site_id]);
        $this->get(route('services.show', $service))->assertSee('Nextcloud nie działa');

        $values = MailTemplates::values(new Site(['customer_id' => $this->customer->id]));
        $this->assertSame('Nextcloud Kreatywnych (https://nc.knc.example)', $values['usluga']);
    }

    public function test_service_with_fees_cannot_be_deleted(): void
    {
        $service = $this->service();
        Subscription::create(['service_id' => $service->id, 'product_id' => $this->product->id, 'starts_on' => today()]);
        $this->delete(route('services.destroy', $service))->assertSessionHas('error');
        $this->assertModelExists($service);

        $empty = $this->service(['name' => 'Pusta', 'url' => null]);
        $this->delete(route('services.destroy', $empty))->assertRedirect(route('customers.show', $this->customer));
        $this->assertModelMissing($empty);
    }
}
