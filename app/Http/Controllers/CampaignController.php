<?php

namespace App\Http\Controllers;

use App\Hub\Campaigns;
use App\Hub\CustomerFilter;
use App\Hub\Tickets\HtmlSanitizer;
use App\Hub\Tickets\MimeMessage;
use App\Models\Customer;
use App\Models\MailCampaign;
use App\Models\MailTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Masowa korespondencja: podgląd i potwierdzenie, historia wysyłek. */
class CampaignController extends Controller
{
    /** Historia wysyłek; przełączniki Produkcja/Demo: wysyłki z choć jednym odbiorcą danego rodzaju (bez witryny = produkcja). */
    public function index(Request $request)
    {
        $filter = new CustomerFilter($request->only('env'));
        $env = $filter->get('env');

        return view('campaigns.index', [
            'filter' => $filter,
            'campaigns' => MailCampaign::with('user')
                ->when($env === 'demo', fn ($q) => $q->whereHas('recipients.site', fn ($s) => CustomerFilter::demoSites($s)))
                ->when($env === 'prod', fn ($q) => $q->whereHas('recipients', fn ($r) => $r->where(fn ($r) => $r
                    ->whereNull('site_id')->orWhereHas('site', fn ($s) => CustomerFilter::demoSites($s, false)))))
                ->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(MailCampaign $campaign)
    {
        return view('campaigns.show', [
            'campaign' => $campaign,
            'recipients' => $campaign->recipients()->with('site')->orderBy('id')->paginate(100),
            'pending' => $campaign->pendingCount(),
        ]);
    }

    /** Podgląd: liczba odbiorców, pominięci z powodem, mail pierwszego odbiorcy. */
    public function create(Request $request)
    {
        [$template, $filter, $scope, $perSite, $customers] = $this->input($request);
        $free = $template->getAttribute('format') === 'html';
        if ($free && $request->isMethod('post')) {
            $this->validateFree($request);
        }
        $composing = $free && ($template->subject === '' || trim(MimeMessage::htmlToText((string) $template->body)) === '');
        $plan = $composing ? collect() : Campaigns::plan($template, $customers, $filter, $perSite);
        $first = $plan->firstWhere('status', 'pending');

        return view('campaigns.create', [
            'template' => $template,
            'templates' => MailTemplate::orderBy('sort')->orderBy('name')->get(),
            'filter' => $filter,
            'scope' => $scope,
            'perSite' => $perSite,
            'ids' => $customers->pluck('id')->all(),
            'customerCount' => $customers->count(),
            'plan' => $plan,
            'toSend' => $plan->where('status', 'pending'),
            'skipped' => $plan->where('status', 'skipped'),
            'first' => $first,
            'mailConfigured' => Campaigns::mailConfigured(),
            'free' => $free,
            'composing' => $composing,
        ]);
    }

    public function store(Request $request)
    {
        [$template, $filter, $scope, $perSite, $customers] = $this->input($request);
        $request->validate([
            'confirm' => ['accepted'],
            'expected' => ['required', 'integer'],
        ], ['confirm.accepted' => 'Zaznacz potwierdzenie wysyłki.']);
        if ($template->getAttribute('format') === 'html') {
            $this->validateFree($request);
        }

        $plan = Campaigns::plan($template, $customers, $filter, $perSite);
        $toSend = $plan->where('status', 'pending')->count();
        if ($toSend !== (int) $request->input('expected')) {
            return redirect()->route('campaigns.create', $request->except(['_token', 'confirm', 'expected', 'with_footer', 'subject', 'body']))
                ->withInput($request->only('subject', 'body'))->with('error', "Liczba odbiorców zmieniła się (teraz {$toSend}). Sprawdź podgląd jeszcze raz.");
        }
        if ($toSend === 0) {
            return back()->with('error', 'Nie ma do kogo wysłać: wszyscy odbiorcy są pominięci.');
        }

        $campaign = Campaigns::create($template, $plan, $filter, $scope, $perSite, $request->boolean('with_footer'), $request->user());
        if (! Campaigns::canSendNow()) {
            return redirect()->route('campaigns.show', $campaign)
                ->with('status', "Wysyłka #{$campaign->id} czeka w kolejce. Maile wyjdą partiami co minutę.");
        }
        Campaigns::sendBatch($campaign);

        return redirect()->route('campaigns.show', $campaign)
            ->with('status', "Wysyłka #{$campaign->id} rozpoczęta. Pozostałe maile wyjdą partiami co minutę.");
    }

    /** Następna partia od razu (bez czekania na harmonogram). */
    public function sendNow(MailCampaign $campaign)
    {
        if (! Campaigns::canSendNow()) {
            return back()->with('status', 'Maile wyjdą z harmonogramu w ciągu minuty (serwer nie pozwala wysyłać ich prosto z panelu).');
        }
        $n = Campaigns::sendBatch($campaign);

        return back()->with('status', "Obsłużono maili: {$n}.");
    }

    /** @return array{0: MailTemplate, 1: CustomerFilter, 2: string, 3: string, 4: Collection<int, Customer>} */
    private function input(Request $request): array
    {
        $free = $request->input('template') === 'free';
        $data = $request->validate([
            'template' => ['required', $free ? Rule::in(['free']) : Rule::exists('mail_templates', 'id')],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:200000'],
            'scope' => ['required', Rule::in(['selected', 'filter'])],
            'per_site' => ['nullable', Rule::in(array_keys(Campaigns::PER_SITE))],
            'ids' => ['array', 'required_if:scope,selected'],
            'ids.*' => ['integer'],
        ], [
            'template.required' => 'Wybierz szablon maila.',
            'ids.required_if' => 'Zaznacz co najmniej jednego klienta albo wyślij do wszystkich z filtra.',
        ]);
        $filter = new CustomerFilter($request->all());
        $query = $filter->customers()->orderBy('name');
        if ($data['scope'] === 'selected') {
            $query->whereIn('id', $data['ids']);
        }

        $template = $free ? self::freeTemplate((string) ($data['subject'] ?? ''), (string) ($data['body'] ?? '')) : MailTemplate::findOrFail($data['template']);

        return [$template, $filter, $data['scope'], $data['per_site'] ?? ($free ? 'first' : 'each'), $query->get()];
    }

    /** Dowolna treść (bez zapisanego szablonu): temat i HTML z edytora, oczyszczony. */
    private static function freeTemplate(string $subject, string $body): MailTemplate
    {
        $template = new MailTemplate(['name' => 'Dowolna treść', 'subject' => trim($subject), 'body' => trim($body) !== '' ? HtmlSanitizer::fromEditor($body) : '']);
        $template->setAttribute('format', 'html');

        return $template;
    }

    private function validateFree(Request $request): void
    {
        $errors = [];
        if (trim((string) $request->input('subject')) === '') {
            $errors['subject'] = 'Wpisz temat maila.';
        } elseif (mb_strlen((string) $request->input('subject')) > 200) {
            $errors['subject'] = 'Temat może mieć najwyżej 200 znaków.';
        }
        if (trim(MimeMessage::htmlToText(HtmlSanitizer::fromEditor((string) $request->input('body')))) === '') {
            $errors['body'] = 'Wpisz treść maila.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
