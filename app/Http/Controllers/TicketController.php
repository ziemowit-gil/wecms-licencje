<?php

namespace App\Http\Controllers;

use App\Hub\Tickets\HtmlSanitizer;
use App\Hub\Tickets\MimeMessage;
use App\Hub\Tickets\Outbox;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Helpdesk w panelu: lista zgłoszeń z filtrami, wątek, odpowiedź (kolejka), notatka, stan, przypisanie. */
class TicketController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('stan', 'aktywne');
        $customerId = $request->query('klient');
        $siteId = $request->query('witryna');
        $search = trim((string) $request->query('q', ''));

        $query = Ticket::with('customer', 'site', 'service', 'subscription.product')
            ->when(array_key_exists($status, Ticket::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($status === 'aktywne', fn ($q) => $q->active())
            ->when($customerId === 'brak', fn ($q) => $q->whereNull('customer_id'))
            ->when(is_numeric($customerId), fn ($q) => $q->where('customer_id', (int) $customerId))
            ->when(is_numeric($siteId), fn ($q) => $q->where('site_id', (int) $siteId))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('subject', 'like', "%{$search}%")
                ->orWhere('requester_email', 'like', "%{$search}%")->orWhere('requester_name', 'like', "%{$search}%")
                ->orWhere('id', ltrim($search, '#'))))
            ->orderByRaw("case status when 'open' then 0 when 'pending' then 1 else 2 end")
            ->orderByDesc('last_message_at')->orderByDesc('id');

        return view('tickets.index', [
            'tickets' => $query->paginate(30)->withQueryString(),
            'counts' => Ticket::select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
            'customerId' => $customerId,
            'siteId' => $siteId,
            'search' => $search,
            'customers' => Customer::orderBy('name')->pluck('name', 'id'),
            'sites' => Site::orderBy('domain')->pluck('domain', 'id'),
            'mailbox' => DB::table('helpdesk_mailbox_state')->where('folder', (string) config('helpdesk.imap.folder', 'INBOX'))->first(),
            'queued' => TicketMessage::where('delivery', 'queued')->count(),
        ]);
    }

    public function show(Ticket $ticket)
    {
        $ticket->load('messages.user', 'messages.attachments', 'customer', 'site', 'service', 'subscription.product', 'subscription.site');
        $customerSites = $ticket->customer ? $ticket->customer->sites()->get() : collect();
        $customerServices = $ticket->customer ? $ticket->customer->services()->get() : collect();
        $subscriptions = Subscription::with('product', 'site', 'service')
            ->where(fn ($q) => $q->whereIn('site_id', $customerSites->pluck('id')->push($ticket->site_id)->filter())
                ->orWhereIn('service_id', $customerServices->pluck('id')->push($ticket->service_id)->filter()))
            ->orderBy('cancelled_at')->get();

        return view('tickets.show', [
            'ticket' => $ticket,
            'customers' => Customer::orderBy('name')->pluck('name', 'id'),
            'sites' => ($customerSites->isNotEmpty() ? $customerSites : Site::orderBy('domain')->get())->pluck('domain', 'id'),
            'services' => ($customerServices->isNotEmpty() ? $customerServices : Service::orderBy('name')->get())->mapWithKeys(fn ($s) => [$s->id => $s->kindLabel().': '.$s->label()]),
            'subscriptions' => $subscriptions->mapWithKeys(fn (Subscription $s) => [$s->id => $s->product->name.' — '.$s->ownerLabel().($s->isValid() ? '' : ' ('.mb_strtolower($s->statusLabel()).')')]),
            'others' => Ticket::where('id', '!=', $ticket->id)->where(fn ($q) => $q->where('requester_email', $ticket->requester_email)
                ->when($ticket->customer_id, fn ($w) => $w->orWhere('customer_id', $ticket->customer_id)))->latest('last_message_at')->limit(10)->get(),
        ]);
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:100000'],
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
        ], [], ['body' => 'treść odpowiedzi', 'status' => 'stan po wysłaniu']);

        $html = HtmlSanitizer::fromEditor($data['body']);
        if (trim(MimeMessage::htmlToText($html)) === '') {
            return back()->withErrors(['body' => 'Wpisz treść odpowiedzi.'])->withInput();
        }
        Outbox::queueReply($ticket, $html, $request->user());
        $ticket->forceFill(['last_message_at' => now()])->setStatus($data['status']);
        Activity::log("Odpowiedź w zgłoszeniu #{$ticket->id} ({$ticket->requester_email}).", customer: $ticket->customer, site: $ticket->site);

        return redirect()->route('tickets.show', $ticket)->with('status', config('helpdesk.send_enabled')
            ? 'Odpowiedź czeka w kolejce i wyjdzie w ciągu minuty.'
            : 'Odpowiedź zapisana w kolejce. Wysyłka jest wyłączona (HELPDESK_SEND_ENABLED), więc wyjdzie po jej włączeniu.');
    }

    public function note(Request $request, Ticket $ticket)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:100000']], [], ['note' => 'treść notatki']);
        $html = HtmlSanitizer::fromEditor($data['note']);
        $text = MimeMessage::htmlToText($html);
        if (trim($text) === '') {
            return back()->withErrors(['note' => 'Wpisz treść notatki.'])->withInput();
        }
        $ticket->messages()->create(['type' => 'note', 'user_id' => $request->user()->id, 'body' => $text, 'body_html' => $html]);
        $ticket->touch();

        return redirect()->route('tickets.show', $ticket)->with('status', 'Notatka dodana. Klient jej nie widzi.');
    }

    public function status(Request $request, Ticket $ticket)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Ticket::STATUSES))]]);
        $ticket->setStatus($data['status']);

        return redirect()->route('tickets.show', $ticket)->with('status', 'Stan zgłoszenia: '.mb_strtolower($ticket->statusLabel()).'.');
    }

    public function assign(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'subscription_id' => ['nullable', 'integer', 'exists:subscriptions,id'],
        ], [], ['customer_id' => 'klient', 'site_id' => 'witryna', 'service_id' => 'usługa dodatkowa', 'subscription_id' => 'usługa']);

        $customerId = $data['customer_id'] ?? null;
        $site = isset($data['site_id']) ? Site::find($data['site_id']) : null;
        $service = isset($data['service_id']) ? Service::find($data['service_id']) : null;
        $subscription = isset($data['subscription_id']) ? Subscription::with('site', 'service')->find($data['subscription_id']) : null;
        $site ??= $subscription?->site;
        $service ??= $site ? null : $subscription?->service;
        $customerId ??= $site?->customer_id ?? $service?->customer_id;

        $errors = [];
        if ($site && $customerId && $site->customer_id !== (int) $customerId) {
            $errors[isset($data['site_id']) ? 'site_id' : 'subscription_id'] = isset($data['site_id'])
                ? 'Ta witryna należy do innego klienta.' : 'Ta usługa należy do innego klienta.';
        }
        if ($service && $customerId && $service->customer_id !== (int) $customerId) {
            $errors[isset($data['service_id']) ? 'service_id' : 'subscription_id'] = 'Ta usługa dodatkowa należy do innego klienta.';
        }
        if ($subscription && $site && $subscription->site_id !== $site->id) {
            $errors['subscription_id'] = 'Ta usługa dotyczy innej witryny.';
        } elseif ($subscription && $service && $subscription->service_id !== $service->id) {
            $errors['subscription_id'] = 'Ta opłata dotyczy innej usługi dodatkowej.';
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        // Zmiana klienta bez wskazania witryny czyści witrynę i usługę poprzedniego klienta.
        $ticket->forceFill(['customer_id' => $customerId, 'site_id' => $site?->id, 'service_id' => $service?->id, 'subscription_id' => $subscription?->id])->save();

        return redirect()->route('tickets.show', $ticket)->with('status', 'Zapisano przypisanie zgłoszenia.');
    }

    public function retry(TicketMessage $message)
    {
        abort_unless($message->delivery === 'failed', 404);
        $message->forceFill(['delivery' => 'queued', 'attempts' => 0, 'error' => null])->save();

        return redirect()->route('tickets.show', $message->ticket_id)->with('status', 'Wiadomość wróciła do kolejki.');
    }

    public function attachment(TicketAttachment $attachment)
    {
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->filename);
    }
}
