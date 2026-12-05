<?php

namespace App\Http\Controllers;

use App\Hub\Campaigns;
use App\Hub\CustomerFilter;
use App\Models\Customer;
use App\Models\MailCampaign;
use App\Models\MailTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
        $plan = Campaigns::plan($template, $customers, $filter, $perSite);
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
        ]);
    }

    public function store(Request $request)
    {
        [$template, $filter, $scope, $perSite, $customers] = $this->input($request);
        $request->validate([
            'confirm' => ['accepted'],
            'expected' => ['required', 'integer'],
        ], ['confirm.accepted' => 'Zaznacz potwierdzenie wysyłki.']);

        $plan = Campaigns::plan($template, $customers, $filter, $perSite);
        $toSend = $plan->where('status', 'pending')->count();
        if ($toSend !== (int) $request->input('expected')) {
            return redirect()->route('campaigns.create', $request->except(['_token', 'confirm', 'expected', 'with_footer']))
                ->with('error', "Liczba odbiorców zmieniła się (teraz {$toSend}). Sprawdź podgląd jeszcze raz.");
        }
        if ($toSend === 0) {
            return back()->with('error', 'Nie ma do kogo wysłać: wszyscy odbiorcy są pominięci.');
        }

        $campaign = Campaigns::create($template, $plan, $filter, $scope, $perSite, $request->boolean('with_footer'), $request->user());
        Campaigns::sendBatch($campaign);

        return redirect()->route('campaigns.show', $campaign)
            ->with('status', "Wysyłka #{$campaign->id} rozpoczęta. Pozostałe maile wyjdą partiami co minutę.");
    }

    /** Następna partia od razu (bez czekania na harmonogram). */
    public function sendNow(MailCampaign $campaign)
    {
        $n = Campaigns::sendBatch($campaign);

        return back()->with('status', "Obsłużono maili: {$n}.");
    }

    /** @return array{0: MailTemplate, 1: CustomerFilter, 2: string, 3: string, 4: \Illuminate\Support\Collection<int, Customer>} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'template' => ['required', 'integer', Rule::exists('mail_templates', 'id')],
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

        return [MailTemplate::findOrFail($data['template']), $filter, $data['scope'], $data['per_site'] ?? 'each', $query->get()];
    }
}
