<?php

namespace Tests\Feature;

use App\Hub\Tickets\Mailbox;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class FakeMailbox implements Mailbox
{
    public array $seen = [];

    public function __construct(public array $messages = [], public int $validity = 1) {}

    public function uidValidity(): int
    {
        return $this->validity;
    }

    public function lastUid(): int
    {
        return $this->messages ? max(array_keys($this->messages)) : 0;
    }

    public function uidsAfter(int $afterUid): array
    {
        $uids = array_values(array_filter(array_keys($this->messages), fn ($u) => $u > $afterUid));
        sort($uids);

        return $uids;
    }

    public function uidsSince(\DateTimeInterface $since): array
    {
        return $this->uidsAfter(0);
    }

    public function raw(int $uid): string
    {
        return $this->messages[$uid];
    }

    public function markSeen(int $uid): void
    {
        $this->seen[] = $uid;
    }

    public function close(): void {}
}

class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'helpdesk.address' => 'cmssupport@feer.org.pl',
            'helpdesk.fetch_enabled' => true,
            'helpdesk.send_enabled' => false,
            'helpdesk.auto_reply' => true,
            'helpdesk.smtp.host' => '',
            'mail.default' => 'array',
            'mail.from.address' => 'feer@feer.usermd.net',
        ]);
        $this->mailbox = new FakeMailbox([1 => $this->mail('stary@example.org', 'Stara wiadomość')]);
        $this->app->instance(Mailbox::class, $this->mailbox);
    }

    private function mail(string $from, string $subject, string $body = "Dzień dobry,\nnie działa formularz.", array $headers = [], ?string $id = null): string
    {
        $lines = ["From: Anna Nowak <{$from}>", 'To: cmssupport@feer.org.pl', "Subject: {$subject}",
            'Message-ID: <'.($id ?? uniqid('m', true).'@mail.example').'>', 'Date: Fri, 11 Dec 2026 10:00:00 +0100',
            'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit'];

        return implode("\r\n", array_merge($lines, $headers))."\r\n\r\n".$body."\r\n";
    }

    /** Pierwsze pobranie zapamiętuje stan skrzynki, następne importuje nowe wiadomości. */
    private function deliver(string ...$raws): void
    {
        if (! \DB::table('helpdesk_mailbox_state')->exists()) {
            $this->artisan('hub:helpdesk-fetch')->expectsOutputToContain('Pierwsze połączenie')->assertSuccessful();
        }
        foreach ($raws as $raw) {
            $this->mailbox->messages[$this->mailbox->lastUid() + 1] = $raw;
        }
        $this->artisan('hub:helpdesk-fetch')->assertSuccessful();
    }

    private function customerWithSite(): array
    {
        $customer = Customer::create(['name' => 'Fundacja Przykład', 'email' => 'biuro@fundacja.example.org']);
        $site = Site::create(['customer_id' => $customer->id, 'name' => 'Strona', 'domain' => 'www.fundacja.example.org', 'hosting' => 'own']);

        return [$customer, $site];
    }

    public function test_first_run_only_remembers_mailbox_and_new_mail_creates_matched_ticket_with_auto_reply(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->deliver($this->mail('biuro@fundacja.example.org', 'Nie działa formularz'));

        $this->assertSame(1, Ticket::count(), 'stara poczta sprzed przełączenia nie trafia do helpdesku');
        $ticket = Ticket::first();
        $this->assertSame('Nie działa formularz', $ticket->subject);
        $this->assertSame('open', $ticket->status);
        $this->assertSame($customer->id, $ticket->customer_id);
        $this->assertSame($site->id, $ticket->site_id);
        $this->assertSame([2], $this->mailbox->seen);

        $auto = $ticket->messages()->where('type', 'auto')->first();
        $this->assertSame('queued', $auto->delivery);
        $this->assertStringContainsString('[#'.$ticket->id.']', $auto->subject);
    }

    public function test_matching_by_domain_and_free_mail_domains(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->deliver(
            $this->mail('ksiegowa@fundacja.example.org', 'Faktura'),
            $this->mail('ktos@gmail.com', 'Pytanie'),
        );

        $this->assertSame($customer->id, Ticket::where('subject', 'Faktura')->value('customer_id'));
        $this->assertSame($site->id, Ticket::where('subject', 'Faktura')->value('site_id'));
        $this->assertNull(Ticket::where('subject', 'Pytanie')->value('customer_id'));
    }

    public function test_replies_thread_by_headers_subject_number_and_re(): void
    {
        $this->deliver($this->mail('anna@example.org', 'Problem z logowaniem', id: 'pierwsza@mail.example'));
        $ticket = Ticket::first();
        $ticket->setStatus('pending');
        $auto = $ticket->messages()->where('type', 'auto')->first();

        $this->deliver(
            $this->mail('anna@example.org', 'Odp: coś innego', headers: ['In-Reply-To: <'.$auto->message_id.'>']),
            $this->mail('kolega@example.org', 'Re: Problem z logowaniem [#'.$ticket->id.']'),
            $this->mail('anna@example.org', 'RE: Problem z logowaniem'),
            $this->mail('obcy@inna.example', 'Re: przejęcie [#'.$ticket->id.']'),
        );

        $this->assertSame(4, $ticket->messages()->where('type', 'incoming')->count());
        $this->assertSame('open', $ticket->fresh()->status, 'odpowiedź klienta otwiera zgłoszenie');
        $this->assertSame(2, Ticket::count(), 'numer z cudzego adresu nie dopisuje do zgłoszenia');
        $this->assertSame(2, TicketMessage::where('type', 'auto')->count());
    }

    public function test_mime_encoded_html_attachment_and_automated_mail(): void
    {
        $raw = implode("\r\n", [
            'From: =?ISO-8859-2?Q?Pawe=B3_=AFak?= <pawel@example.org>',
            'To: cmssupport@feer.org.pl',
            'Subject: =?UTF-8?B?WmHFvMOzxYLEhyBnxJnFm2zEhSBqYcW6xYQ=?=',
            'Message-ID: <mime@mail.example>',
            'Auto-Submitted: auto-replied',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="ZEW"',
            '',
            '--ZEW',
            'Content-Type: multipart/alternative; boundary="WEW"',
            '',
            '--WEW',
            'Content-Type: text/html; charset=ISO-8859-2',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            '<p>Pr=F3ba <b>tre=B6ci</b></p><p>Druga linia</p>',
            '--WEW--',
            '--ZEW',
            'Content-Type: application/pdf',
            "Content-Disposition: attachment; filename*=UTF-8''umowa%20%C5%BC%C3%B3%C5%82ta.pdf",
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF-1.4 test'),
            '--ZEW--',
            '',
        ]);
        $this->deliver($raw);

        $ticket = Ticket::first();
        $this->assertSame('Zażółć gęślą jaźń', $ticket->subject);
        $this->assertSame('Paweł Żak', $ticket->requester_name);
        $message = $ticket->messages()->where('type', 'incoming')->first();
        $this->assertSame("Próba treści\nDruga linia", $message->body);
        $attachment = $message->attachments()->first();
        $this->assertSame('umowa żółta.pdf', $attachment->filename);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame(0, TicketMessage::where('type', 'auto')->count(), 'bez potwierdzenia do automatów');

        $this->actingAs(User::factory()->create());
        $this->get(route('tickets.attachment', $attachment))->assertOk()->assertDownload();
    }

    public function test_panel_list_thread_reply_note_status_and_assignment(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $other = Site::create(['customer_id' => Customer::create(['name' => 'Inny'])->id, 'name' => 'Inna', 'domain' => 'inna.example', 'hosting' => 'client']);
        $product = Product::create(['code' => 'opieka', 'name' => 'Opieka techniczna', 'type' => 'service', 'period' => 'year']);
        $service = Subscription::create(['site_id' => $site->id, 'product_id' => $product->id, 'starts_on' => today()]);
        $foreign = Subscription::create(['site_id' => $other->id, 'product_id' => $product->id, 'starts_on' => today()]);
        $this->deliver($this->mail('ktos@gmail.com', 'Pomocy', "Nie działa.\n\nW dniu 10.12.2026 o 10:00 Zespół napisał:\n> stara treść"));
        $ticket = Ticket::first();
        $this->actingAs($user = User::factory()->create());

        $this->get(route('tickets.index'))->assertOk()->assertSee('Pomocy')->assertSee('Otwarte')->assertSee('nieprzypisane');
        $this->get(route('tickets.index', ['klient' => 'brak']))->assertSee('Pomocy');
        $this->get(route('tickets.index', ['stan' => 'closed']))->assertDontSee('Pomocy');
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Nie działa.')->assertSee('Pokaż cytowaną treść')
            ->assertSee('Potwierdzenie automatyczne')->assertSee('W kolejce do wysłania');

        $this->post(route('tickets.reply', $ticket), ['body' => '', 'status' => 'pending'])->assertSessionHasErrors('body');
        $this->post(route('tickets.reply', $ticket), ['body' => 'Proszę wyczyścić pamięć podręczną.', 'status' => 'pending'])
            ->assertRedirect(route('tickets.show', $ticket))->assertSessionHas('status', fn ($s) => str_contains($s, 'wyłączona'));
        $this->assertSame('pending', $ticket->fresh()->status);

        $this->post(route('tickets.note', $ticket), ['note' => 'Klient dzwonił.'])->assertRedirect();
        $this->assertSame($user->id, $ticket->messages()->where('type', 'note')->value('user_id'));

        $this->post(route('tickets.assign', $ticket), ['customer_id' => $customer->id, 'subscription_id' => $foreign->id])->assertSessionHasErrors('subscription_id');
        $this->post(route('tickets.assign', $ticket), ['subscription_id' => $service->id])->assertRedirect();
        $ticket->refresh();
        $this->assertSame([$customer->id, $site->id, $service->id], [$ticket->customer_id, $ticket->site_id, $ticket->subscription_id]);

        $this->post(route('tickets.status', $ticket), ['status' => 'closed']);
        $this->assertNotNull($ticket->fresh()->closed_at);

        $this->get(route('customers.show', $customer))->assertSee('Pomocy')->assertSee('Opieka techniczna');
        $this->get(route('sites.show', $site))->assertSee('Pomocy');
        $this->get(route('tickets.index', ['stan' => 'wszystkie', 'witryna' => $site->id]))->assertSee('Pomocy');

        // Kolejny mail z tego adresu trafia do przypisanego wcześniej klienta.
        $this->deliver($this->mail('ktos@gmail.com', 'Nowa sprawa'));
        $this->assertSame($customer->id, Ticket::where('subject', 'Nowa sprawa')->value('customer_id'));
    }

    public function test_queue_waits_when_sending_disabled_then_sends_with_thread_headers(): void
    {
        $this->deliver($this->mail('anna@example.org', 'Problem', id: 'klient-1@mail.example'));
        $ticket = Ticket::first();
        $this->actingAs(User::factory()->create());
        $this->post(route('tickets.reply', $ticket), ['body' => 'Już działa.', 'status' => 'pending']);

        $this->artisan('hub:helpdesk-send')->expectsOutputToContain('wyłączona')->assertSuccessful();
        $this->assertSame(2, TicketMessage::where('delivery', 'queued')->count());

        config(['helpdesk.send_enabled' => true]);
        $this->artisan('hub:helpdesk-send')->expectsOutputToContain('Obsłużono wiadomości: 2')->assertSuccessful();
        $this->assertSame(2, TicketMessage::where('delivery', 'sent')->count());

        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $sent);
        $email = $sent[1]->getOriginalMessage();
        $this->assertSame('Re: Problem [#'.$ticket->id.']', $email->getSubject());
        $this->assertSame('anna@example.org', $email->getTo()[0]->getAddress());
        $this->assertSame('feer@feer.usermd.net', $email->getFrom()[0]->getAddress());
        $this->assertSame('cmssupport@feer.org.pl', $email->getReplyTo()[0]->getAddress());
        $this->assertSame(['klient-1@mail.example'], $email->getHeaders()->get('In-Reply-To')->getIds());
        $this->assertStringContainsString('Już działa.', $email->getTextBody());
        $this->assertStringContainsString('> Dzień dobry,', $email->getTextBody());
        $this->assertSame('auto-replied', $sent[0]->getOriginalMessage()->getHeaders()->get('Auto-Submitted')->getBodyAsString());

        // Odpowiedź klienta na naszą wiadomość wraca do zgłoszenia po Message-ID.
        $ours = $ticket->messages()->where('type', 'reply')->first();
        $this->deliver($this->mail('anna@example.org', 'Odp: x', headers: ['References: <'.$ours->message_id.'>']));
        $this->assertSame(1, Ticket::count());
    }

    public function test_failed_sending_retries_then_marks_failed_and_can_be_requeued(): void
    {
        config(['helpdesk.send_enabled' => true, 'helpdesk.send_attempts' => 2, 'helpdesk.smtp.host' => 'smtp.invalid.example', 'helpdesk.smtp.port' => 2525]);
        $this->deliver($this->mail('anna@example.org', 'Problem'));
        $auto = TicketMessage::where('type', 'auto')->first();
        Mail::shouldReceive('purge')->andReturnNull();
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('SMTP niedostępny'));

        $this->artisan('hub:helpdesk-send');
        $this->assertSame('queued', $auto->fresh()->delivery);
        $this->artisan('hub:helpdesk-send');
        $this->assertSame('failed', $auto->fresh()->delivery);
        $this->assertSame('SMTP niedostępny', $auto->fresh()->error);

        $this->actingAs(User::factory()->create());
        $this->get(route('tickets.show', $auto->ticket_id))->assertSee('Błąd wysyłki')->assertSee('Wyślij ponownie');
        $this->post(route('tickets.retry', $auto))->assertRedirect();
        $this->assertSame(['queued', 0], [$auto->fresh()->delivery, $auto->fresh()->attempts]);
    }

    public function test_fetch_disabled_and_connection_error_is_shown(): void
    {
        config(['helpdesk.fetch_enabled' => false]);
        $this->artisan('hub:helpdesk-fetch')->expectsOutputToContain('wyłączone')->assertSuccessful();

        config(['helpdesk.fetch_enabled' => true]);
        $this->app->bind(Mailbox::class, fn () => throw new RuntimeException('Nie udało się połączyć ze skrzynką: AUTHENTICATIONFAILED'));
        $this->artisan('hub:helpdesk-fetch')->assertFailed();

        $this->actingAs(User::factory()->create());
        $this->get(route('tickets.index'))->assertSee('AUTHENTICATIONFAILED');
        $this->get(route('dashboard'))->assertOk()->assertSee('Zgłoszenia czekające na odpowiedź');
    }

    public function test_duplicate_message_and_own_address_are_skipped(): void
    {
        $this->deliver(
            $this->mail('anna@example.org', 'Raz', id: 'dup@mail.example'),
            $this->mail('anna@example.org', 'Raz', id: 'dup@mail.example'),
            $this->mail('cmssupport@feer.org.pl', 'Pętla'),
        );
        $this->assertSame(1, Ticket::count());
    }

    public function test_editor_html_is_sanitized_and_sent_as_multipart(): void
    {
        config(['helpdesk.send_enabled' => true, 'helpdesk.auto_reply' => false]);
        $this->deliver($this->mail('anna@example.org', 'Problem'));
        $ticket = Ticket::first();
        $this->actingAs(User::factory()->create());

        $this->post(route('tickets.reply', $ticket), ['body' => '<p>&nbsp;</p>', 'status' => 'pending'])->assertSessionHasErrors('body');
        $this->post(route('tickets.reply', $ticket), ['status' => 'pending', 'body' => '<p style="color:red" onclick="alert(1)">Proszę <strong>zalogować się</strong> '
            .'<a href="https://cmslicense.feer.org.pl/pomoc" onmouseover="x()">tutaj</a> i <a href="javascript:alert(1)">nie tu</a>.</p>'
            .'<script>alert(1)</script><ul><li>krok 1</li></ul><img src="https://tracker.example/x.png" alt="logo"><span class="MsoNormal">Word</span>']);

        $reply = $ticket->messages()->where('type', 'reply')->first();
        $this->assertStringNotContainsString('script', $reply->body_html);
        $this->assertStringNotContainsString('onclick', $reply->body_html);
        $this->assertStringNotContainsString('style=', $reply->body_html);
        $this->assertStringNotContainsString('javascript:', $reply->body_html);
        $this->assertStringNotContainsString('<img', $reply->body_html);
        $this->assertStringNotContainsString('MsoNormal', $reply->body_html);
        $this->assertStringContainsString('<strong>zalogować się</strong>', $reply->body_html);
        $this->assertStringContainsString('<a href="https://cmslicense.feer.org.pl/pomoc" rel="noopener noreferrer nofollow">tutaj</a>', $reply->body_html);
        $this->assertStringContainsString('tutaj (https://cmslicense.feer.org.pl/pomoc)', $reply->body);
        $this->assertStringContainsString('- krok 1', $reply->body);

        $this->artisan('hub:helpdesk-send')->assertSuccessful();
        $email = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
        $this->assertStringContainsString('<strong>zalogować się</strong>', $email->getHtmlBody());
        $this->assertStringContainsString('<blockquote', $email->getHtmlBody());
        $this->assertStringContainsString('Zgłoszenie nr '.$ticket->id, $email->getHtmlBody());
        $this->assertStringContainsString('zalogować się tutaj (https://cmslicense.feer.org.pl/pomoc)', $email->getTextBody());

        $this->post(route('tickets.note', $ticket), ['note' => '<p>Sprawdzić <em>logi</em></p><iframe src="https://zly.example"></iframe>']);
        $note = $ticket->messages()->where('type', 'note')->first();
        $this->assertSame('<p>Sprawdzić <em>logi</em></p>', $note->body_html);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('<em>logi</em>', false)
            ->assertSee('vendor/ckeditor5/ckeditor.js', false)->assertSee('Alt+F10');
    }

    public function test_incoming_html_is_shown_cleaned_without_remote_images_and_with_quote_collapsed(): void
    {
        $raw = implode("\r\n", [
            'From: anna@example.org', 'To: cmssupport@feer.org.pl', 'Subject: HTML', 'Message-ID: <html@mail.example>',
            'MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', '',
            '<html><head><style>p{color:red}</style></head><body><div dir="ltr"><p onclick="steal()">Nowa <b>treść</b></p>'
            .'<img src="https://tracker.example/pixel.gif" width="1"><script>alert(1)</script></div>'
            .'<div class="gmail_quote"><div>W dniu wt. zespół napisał:</div><blockquote>stara odpowiedź</blockquote></div></body></html>',
            '',
        ]);
        $this->deliver($raw);
        $message = TicketMessage::where('type', 'incoming')->first();
        $this->assertSame('Nowa treść', strtok($message->body, "\n"));

        $this->actingAs(User::factory()->create());
        $response = $this->get(route('tickets.show', $message->ticket_id))->assertOk();
        $response->assertSee('<p>Nowa <b>treść</b></p>', false)->assertSee('Pokaż cytowaną treść')->assertSee('stara odpowiedź');
        $response->assertDontSee('tracker.example', false)->assertDontSee('steal()', false)->assertDontSee('alert(1)', false)->assertDontSee('color:red', false);
    }
}
