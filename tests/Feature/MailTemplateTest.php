<?php

namespace Tests\Feature;

use App\Hub\MailTemplates;
use App\Hub\OrderService;
use App\Models\Customer;
use App\Models\MailTemplate;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function site(): Site
    {
        $customer = Customer::create(['name' => 'Fundacja Piętrus', 'email' => 'biuro@example.org']);

        return Site::create(['customer_id' => $customer->id, 'name' => 'Piętrus demo', 'domain' => 'demo.example.org', 'hosting' => 'own']);
    }

    public function test_default_templates_are_filled_with_site_data(): void
    {
        $this->assertSame(['demo', 'start', 'platnosc'], MailTemplate::orderBy('sort')->pluck('code')->all());
        $site = $this->site();
        $site->setDemoAccess(true, 'pietrus', 'tajne-haslo-1');
        $site->save();

        $user = User::factory()->create(['name' => 'Jan Kowalski']);
        $this->actingAs($user);

        $demo = MailTemplate::where('code', 'demo')->first();
        $mail = MailTemplates::render($demo, $site->fresh());
        $this->assertSame([], $mail['missing']);
        $this->assertStringContainsString("https://demo.example.org\n", $mail['body']);
        $this->assertStringContainsString("login: pietrus\nhasło: tajne-haslo-1", $mail['body']);
        $this->assertStringContainsString('Jan Kowalski', $mail['body']);
        $this->assertStringNotContainsString('—', $mail['body']);

        // Bez płatności do zapłaty: pola zostają w nawiasach i są zgłoszone.
        $pay = MailTemplate::where('code', 'platnosc')->first();
        $this->assertContains('platnosc_link', MailTemplates::render($pay, $site)['missing']);

        Product::where('code', 'hosting-s89')->update(['price_net' => 100000]);
        $order = app(OrderService::class)->create($site, Product::where('code', 'hosting-s89')->get()->all());
        $mail = MailTemplates::render($pay, $site);
        $this->assertSame([], $mail['missing']);
        $this->assertStringContainsString($order->payUrl(), $mail['body']);
        $this->assertStringContainsString($order->number, $mail['subject']);

        $this->get(route('sites.show', $site))->assertOk()->assertSee('Maile do klienta')->assertSee(route('sites.mail', [$site, $demo]), false);
        $this->get(route('sites.mail', [$site, $demo]))->assertOk()
            ->assertSee('tajne-haslo-1')->assertSee('mailto:biuro@example.org', false)->assertSee('Kopiuj treść');
    }

    public function test_demo_data_is_generated_and_fills_the_mail(): void
    {
        $customer = Customer::create(['name' => 'Fundacja Piętrus', 'email' => 'biuro@example.org']);
        $site = Site::create(['customer_id' => $customer->id, 'name' => 'Piętrus', 'domain' => 'wecms-pietrus.feer.org.pl', 'hosting' => 'own']);
        $this->assertSame('pietrus', $site->suggestDemoLogin());
        $this->assertMatchesRegularExpression('/^[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}$/', Site::generateDemoPassword());

        $this->actingAs(User::factory()->create());
        $demo = MailTemplate::where('code', 'demo')->first();
        $this->get(route('sites.mail', [$site, $demo]))->assertOk()->assertSee('Wygeneruj dane wersji demo');

        $this->post(route('sites.demo-generate', $site), ['mail' => $demo->id])->assertRedirect(route('sites.mail', [$site, $demo]));
        $site->refresh();
        $this->assertTrue($site->demo_enabled);
        $this->assertSame('pietrus', $site->demo_login);
        $this->assertTrue(password_verify($site->demo_password, $site->demo_password_hash));
        $this->assertSame([], MailTemplates::render($demo, $site)['missing']);

        // Ponowne generowanie: login zostaje, hasło nowe.
        $old = $site->demo_password;
        $site->forceFill(['demo_login' => 'wlasny'])->save();
        $this->post(route('sites.demo-generate', $site))->assertRedirect(route('sites.show', $site));
        $this->assertSame('wlasny', $site->fresh()->demo_login);
        $this->assertNotSame($old, $site->fresh()->demo_password);
    }

    public function test_templates_can_be_managed(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('mail-templates.index'))->assertOk()->assertSee('Wersja demo uruchomiona');

        $this->post(route('mail-templates.store'), ['name' => 'Odnowienie', 'code' => 'odnowienie', 'subject' => 'Odnowienie {domena}', 'body' => 'Treść {nieznane}'])
            ->assertRedirect(route('mail-templates.index'));
        $template = MailTemplate::where('code', 'odnowienie')->firstOrFail();

        $mail = MailTemplates::render($template, $this->site());
        $this->assertSame('Odnowienie demo.example.org', $mail['subject']);
        $this->assertSame('Treść {nieznane}', $mail['body']);

        $this->put(route('mail-templates.update', $template), ['name' => 'Odnowienie usług', 'code' => 'odnowienie', 'subject' => 'X', 'body' => 'Y'])->assertRedirect();
        $this->assertSame('Odnowienie usług', $template->fresh()->name);
        $this->post(route('mail-templates.store'), ['name' => 'Dubel', 'code' => 'demo', 'subject' => 'X', 'body' => 'Y'])->assertSessionHasErrors('code');

        $this->delete(route('mail-templates.destroy', $template))->assertRedirect();
        $this->assertNull($template->fresh());
    }
}
