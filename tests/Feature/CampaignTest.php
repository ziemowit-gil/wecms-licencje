<?php

namespace Tests\Feature;

use App\Hub\Campaigns;
use App\Hub\OrderService;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\MailCampaign;
use App\Models\MailTemplate;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $name, ?string $email, array $sites = []): Customer
    {
        $customer = Customer::create(['name' => $name, 'email' => $email]);
        foreach ($sites as $domain => $attrs) {
            $site = Site::create(['customer_id' => $customer->id, 'name' => $domain, 'domain' => $domain, 'hosting' => $attrs['hosting'] ?? 'own', 'server' => $attrs['server'] ?? 's89']);
            if (isset($attrs['edition'])) {
                $site->forceFill(['last_report' => ['edition' => $attrs['edition']]])->save();
            }
            if (isset($attrs['demo'])) {
                $site->setDemoAccess(true, 'demo', 'abcd-efgh-jkmn');
            }
        }

        return $customer;
    }

    public function test_customer_list_filters(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->customer('Alfa', 'alfa@example.org', ['alfa.pl' => ['hosting' => 'own', 'edition' => 'free', 'demo' => true]]);
        $b = $this->customer('Beta', null, ['beta.pl' => ['hosting' => 'client', 'server' => 'h68', 'edition' => 'standard']]);
        $c = $this->customer('Gamma', 'gamma@example.org');

        $product = Product::where('code', 'hosting-s89')->first();
        $product->update(['price_net' => 10000]);
        $site = $a->sites()->first();
        $site->subscriptions()->create(['product_id' => $product->id, 'starts_on' => today(), 'expires_on' => today()->addDays(10)]);
        app(OrderService::class)->create($site, [$product]);

        $names = fn (array $q) => $this->get(route('customers.index', $q))->assertOk()->viewData('customers')->pluck('name')->all();

        $this->assertSame(['Alfa', 'Beta', 'Gamma'], $names([]));
        $this->assertSame(['Beta'], $names(['hosting' => 'client']));
        $this->assertSame(['Beta'], $names(['server' => 'h68']));
        $this->assertSame(['Alfa'], $names(['edition' => 'free']));
        $this->assertSame(['Beta'], $names(['edition' => 'paid']));
        $this->assertSame(['Alfa'], $names(['product' => $product->id]));
        $this->assertSame(['Alfa'], $names(['expiring' => 30]));
        $this->assertSame([], $names(['expiring' => 5]));
        $this->assertSame(['Alfa'], $names(['payments' => 'pending']));
        $this->assertSame([], $names(['payments' => 'overdue']));
        $this->assertSame(['Alfa'], $names(['demo' => 'on']));
        $this->assertSame(['Beta'], $names(['demo' => 'none']));
        $this->assertSame(['Beta'], $names(['email' => 'without']));
        $this->assertSame(['Alfa', 'Gamma'], $names(['email' => 'with']));
        $this->assertSame(['Gamma'], $names(['q' => 'gamma@']));
        // Przełączniki Produkcja / Demo (klient bez witryn = produkcja).
        $this->assertSame(['Beta', 'Gamma'], $names(['env' => 'prod']));
        $this->assertSame(['Alfa'], $names(['env' => 'demo']));
        $this->assertSame([], $names(['env' => 'prod', 'hosting' => 'own']));
        $this->assertSame(['Alfa', 'Beta', 'Gamma'], $names(['env' => 'oba']));
        $this->get(route('customers.index', ['env' => 'demo']))
            ->assertSee('name="env" value="" class="env-toggle" aria-pressed="false"', false)
            ->assertSee('Wyślij do wszystkich z filtra (1)');
        $this->assertSame(['Alfa', 'Beta', 'Gamma'], $names(['hosting' => 'nieznany']));

        // Nasza instalacja (feer.org.pl): pełna na stałe, liczy się jako płatna.
        $c->sites()->create(['name' => 'FEER', 'domain' => 'feer.org.pl', 'hosting' => 'own', 'permanent' => true]);
        $this->assertSame(['Beta', 'Gamma'], $names(['edition' => 'paid']));
        $this->assertSame(['Alfa'], $names(['edition' => 'free']));
        $this->assertSame([], $names(['edition' => 'unknown']));
        $this->get(route('sites.show', $c->sites()->first()))->assertOk()->assertSee('Pełna na stałe')->assertDontSee('Nowa płatność');

        $this->get(route('customers.index'))->assertSee('Wyślij do zaznaczonych')->assertSee('Wyślij do wszystkich z filtra (3)');
    }

    public function test_mass_mail_preview_confirm_and_send(): void
    {
        config(['hub.campaign_batch' => 2]);
        Event::fake([MessageSent::class]);
        $user = User::factory()->create(['name' => 'Jan Kowalski', 'email' => 'jan@feer.example']);
        $this->actingAs($user);

        $a = $this->customer('Alfa', 'alfa@example.org', ['a1.pl' => ['demo' => true], 'a2.pl' => ['demo' => true], 'a3.pl' => []]);
        $this->customer('Beta', null, ['beta.pl' => ['demo' => true]]);
        $this->customer('Gamma', 'gamma@example.org');
        $template = MailTemplate::create(['code' => 'info', 'name' => 'Informacja', 'subject' => 'Ważne: {domena}', 'body' => "Dzień dobry {klient},\n\nlogin: {login}\n\n{podpis}"]);

        $params = ['template' => $template->id, 'scope' => 'filter', 'per_site' => 'each'];
        $preview = $this->get(route('campaigns.create', $params))->assertOk()
            ->assertSee('Podgląd dla: Alfa — a1.pl')->assertSee('Ważne: a1.pl')
            ->assertSee('klient nie ma adresu e-mail')->assertSee('klient nie ma witryny')->assertSee('brak danych: {login}')
            ->assertSee('Poczta panelu nie jest skonfigurowana');
        $this->assertSame(2, $preview->viewData('toSend')->count());
        $this->assertSame(3, $preview->viewData('skipped')->count());

        // Bez potwierdzenia nic nie wychodzi.
        $this->post(route('campaigns.store'), $params + ['expected' => 2])->assertSessionHasErrors('confirm');
        // Zmieniona liczba odbiorców: wraca do podglądu.
        $this->post(route('campaigns.store'), $params + ['expected' => 5, 'confirm' => 1])->assertRedirect();
        $this->assertSame(0, MailCampaign::count());

        $this->post(route('campaigns.store'), $params + ['expected' => 2, 'confirm' => 1])->assertRedirect();
        $campaign = MailCampaign::firstOrFail();
        $this->assertSame(['done', 2, 3, 0, 5], [$campaign->status, $campaign->sent, $campaign->skipped, $campaign->failed, $campaign->total]);
        $this->assertSame('bez filtrów (wszyscy klienci)', $campaign->filters['label']);
        Event::assertDispatchedTimes(MessageSent::class, 2);
        Event::assertDispatched(MessageSent::class, function (MessageSent $e) {
            $email = $e->message;

            return $email->getTo()[0]->getAddress() === 'alfa@example.org'
                && $email->getReplyTo()[0]->getAddress() === 'jan@feer.example'
                && str_contains($email->getTextBody(), 'Jan Kowalski')
                && ! str_contains($email->getTextBody(), 'wysłana automatycznie');
        });

        // Treść w bazie zaszyfrowana, historia przy kliencie i w dzienniku.
        $raw = \DB::table('mail_campaign_recipients')->where('status', 'sent')->value('body');
        $this->assertStringNotContainsString('login: demo', $raw);
        $this->assertSame(2, Activity::where('customer_id', $a->id)->where('description', 'like', 'Wysłano mail%')->count());
        $this->get(route('customers.show', $a))->assertOk()->assertSee('Korespondencja z panelu')->assertSee('Ważne: a2.pl')->assertSee('brak danych: {login}');
        $this->get(route('campaigns.show', $campaign))->assertOk()->assertSee('wysłane 2');
        $this->get(route('campaigns.index'))->assertOk()->assertSee('Informacja');
        $this->get(route('campaigns.index', ['env' => 'demo']))->assertOk()->assertSee('Informacja');
        $this->get(route('campaigns.index', ['env' => 'prod']))->assertOk()->assertSee('Informacja');
        $campaign->recipients()->where(fn ($r) => $r->whereNull('site_id')->orWhereHas('site', fn ($s) => $s->where('domain', 'a3.pl')))->delete();
        $this->get(route('campaigns.index', ['env' => 'prod']))->assertOk()->assertDontSee('Informacja')->assertSee('Brak wysyłek do witryn: produkcja');
    }

    public function test_selected_customers_one_mail_each_batches_and_footer(): void
    {
        config(['hub.campaign_batch' => 1]);
        Event::fake([MessageSent::class]);
        $this->actingAs(User::factory()->create());
        $a = $this->customer('Alfa', 'alfa@example.org', ['a1.pl' => [], 'a2.pl' => []]);
        $b = $this->customer('Beta', 'beta@example.org', ['beta.pl' => []]);
        $this->customer('Gamma', 'gamma@example.org', ['gamma.pl' => []]);
        $template = MailTemplate::create(['code' => 'info', 'name' => 'Informacja', 'subject' => 'Info {domena}', 'body' => 'Treść dla {adres}']);

        $params = ['template' => $template->id, 'scope' => 'selected', 'per_site' => 'first', 'ids' => [$a->id, $b->id]];
        $this->get(route('campaigns.create', ['template' => $template->id, 'scope' => 'selected']))->assertSessionHasErrors('ids');
        $this->assertSame(2, $this->get(route('campaigns.create', $params))->viewData('toSend')->count());

        $this->post(route('campaigns.store'), $params + ['expected' => 2, 'confirm' => 1, 'with_footer' => 1]);
        $campaign = MailCampaign::firstOrFail();
        $this->assertSame(['sending', 1], [$campaign->status, $campaign->sent]);

        $this->artisan('hub:campaigns')->assertSuccessful();
        $campaign->refresh();
        $this->assertSame(['done', 2], [$campaign->status, $campaign->sent]);
        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => str_contains($e->message->getTextBody(), 'wysłana automatycznie')
            && str_contains($e->message->getHtmlBody(), 'wysłana automatycznie'));
        $this->assertSame(['Info a1.pl', 'Info beta.pl'], $campaign->recipients()->orderBy('id')->pluck('subject')->all());
    }

    public function test_free_content_mailing_with_editor_html(): void
    {
        Event::fake([MessageSent::class]);
        config(['mail.default' => 'array']);
        $this->actingAs(User::factory()->create(['name' => 'Jan Kowalski', 'email' => 'jan@feer.example']));
        $alfa = $this->customer('Alfa', 'alfa@example.org', ['alfa.pl' => [], 'alfa2.pl' => []]);
        $this->customer('Gamma', 'gamma@example.org');
        $this->get(route('customers.index'))->assertSee('Dowolna treść (napiszę sam)');

        $base = ['template' => 'free', 'scope' => 'filter'];
        $this->get(route('campaigns.create', $base))->assertOk()->assertSee('Pokaż podgląd')->assertSee('{klient}')
            ->assertSee('vendor/ckeditor5/ckeditor.js', false)->assertDontSee('Potwierdzam wysyłkę');
        $this->post(route('campaigns.create'), $base + ['subject' => '', 'body' => '<p></p>'])->assertSessionHasErrors(['subject', 'body']);

        $body = '<p>Dzień dobry <strong>{klient}</strong>,</p><p onclick="x()">zapraszamy <a href="{adres}">na stronę</a> i <a href="https://feer.org.pl">do nas</a>.</p><script>alert(1)</script>';
        $params = $base + ['subject' => 'Nowości dla {klient}', 'body' => $body];
        $preview = $this->post(route('campaigns.create'), $params)->assertOk()
            ->assertSee('Podgląd dla: Alfa — alfa.pl')->assertSee('Nowości dla Alfa')->assertSee('<strong>Alfa</strong>', false)
            ->assertSee('href="https://alfa.pl"', false)->assertDontSee('alert(1)', false)->assertDontSee('onclick', false);
        // Jeden mail na klienta; klient bez witryny też dostaje mail, ale z polem {adres} jest pominięty.
        $this->assertSame(1, $preview->viewData('toSend')->count());
        $this->assertSame('brak danych: {adres}', $preview->viewData('skipped')->first()['reason']);

        $this->post(route('campaigns.store'), $params + ['per_site' => 'first', 'expected' => 1, 'confirm' => 1])->assertRedirect();
        $campaign = MailCampaign::firstOrFail();
        $this->assertNull($campaign->mail_template_id);
        $this->assertSame('Dowolna treść: Nowości dla {klient}', $campaign->template_name);
        Event::assertDispatched(MessageSent::class, function (MessageSent $e) {
            $email = $e->message;

            return $email->getTo()[0]->getAddress() === 'alfa@example.org' && $email->getSubject() === 'Nowości dla Alfa'
                && str_contains($email->getHtmlBody(), '<strong>Alfa</strong>') && ! str_contains($email->getHtmlBody(), 'script')
                && str_contains($email->getTextBody(), 'na stronę (https://alfa.pl)');
        });

        // Bez pól witryny: mail idzie też do klienta bez witryny.
        $plain = $base + ['subject' => 'Życzenia', 'body' => 'Wesołych Świąt, {klient}!'];
        $preview = $this->post(route('campaigns.create'), $plain)->assertOk()->assertSee('Wesołych Świąt, Alfa!');
        $this->assertSame(2, $preview->viewData('toSend')->count());
    }

    public function test_mailing_replies_go_to_helpdesk(): void
    {
        Event::fake([MessageSent::class]);
        config(['mail.default' => 'array', 'helpdesk.address' => 'cmssupport@feer.example', 'helpdesk.from_name' => 'Wsparcie', 'helpdesk.fetch_enabled' => true]);
        $this->actingAs(User::factory()->create(['name' => 'Jan Kowalski', 'email' => 'jan@feer.example']));
        $this->customer('Gamma', 'gamma@example.org');

        $params = ['template' => 'free', 'scope' => 'filter', 'subject' => 'Nowości', 'body' => '<p>Dzień dobry, {klient}.</p>'];
        $this->post(route('campaigns.store'), $params + ['per_site' => 'first', 'expected' => 1, 'confirm' => 1])->assertRedirect();
        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => $e->message->getReplyTo()[0]->getAddress() === 'cmssupport@feer.example');
        $this->assertTrue(Campaigns::canSendNow());
    }
}
