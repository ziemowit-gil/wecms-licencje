<?php

namespace App\Http\Controllers;

use App\Hub\AdminLogin;
use App\Hub\SiteHealth;
use App\Licensing\LicenseIssuer;
use App\Licensing\PackageBuilder;
use App\Models\Activity;
use App\Models\License;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class SiteController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));
        $hosting = $request->query('hosting');

        return view('sites.index', [
            'search' => $search,
            'hosting' => $hosting,
            'sites' => Site::with('customer')->withCount(['subscriptions' => fn ($q) => $q->whereNull('cancelled_at')])
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")->orWhere('domain', 'like', "%{$search}%")))
                ->when(array_key_exists((string) $hosting, Site::HOSTING), fn ($q) => $q->where('hosting', $hosting))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        return view('sites.form', [
            'site' => new Site(['customer_id' => $request->integer('customer') ?: null, 'hosting' => 'own', 'server' => 's89']),
            'customers' => Customer::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $site = Site::create($this->validated($request));
        Activity::log("Dodano witrynę {$site->domain}.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Witryna dodana. Wygeneruj token, żeby połączyć z nią CMS.');
    }

    public function show(Site $site)
    {
        $site->load(['customer', 'subscriptions' => fn ($q) => $q->with('product', 'license')->orderBy('cancelled_at')->orderBy('expires_on')]);

        return view('sites.show', [
            'site' => $site,
            'orders' => Order::where('site_id', $site->id)->latest('id')->limit(20)->get(),
            'products' => Product::where('active', true)->orderBy('sort')->get(),
            'newToken' => session('new_token'),
            'mailTemplates' => \App\Models\MailTemplate::orderBy('sort')->orderBy('name')->get(),
            'licenses' => License::where('domain', $site->domain)->latest('id')->get(),
            'packageLicense' => PackageBuilder::licenseFor($site),
            'packageInfo' => PackageBuilder::baseInfo(),
        ]);
    }

    public function edit(Site $site)
    {
        return view('sites.form', ['site' => $site, 'customers' => Customer::orderBy('name')->pluck('name', 'id')]);
    }

    public function update(Request $request, Site $site)
    {
        $site->update($this->validated($request, $site));
        Activity::log("Zmieniono dane witryny {$site->domain}.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Zapisano zmiany.');
    }

    public function destroy(Request $request, Site $site)
    {
        $request->validate(['confirm_domain' => ['required', 'string']], ['confirm_domain.required' => 'Wpisz domenę witryny, żeby potwierdzić usunięcie.']);

        if (strtolower(trim((string) $request->input('confirm_domain'))) !== strtolower($site->domain)) {
            return back()->withErrors(['confirm_domain' => 'Wpisana domena nie zgadza się z domeną witryny.']);
        }

        Activity::log('Usunięto witrynę '.$site->domain, customer: $site->customer);
        $site->delete();

        return redirect()->route('sites.index')->with('status', 'Witryna usunięta. Płatności zostały w historii, usługi usunięto.');
    }

    /** „Wydaj paczkę”: aktualne pliki SektorCMS + .env z kluczem + instrukcja, jako ZIP do pobrania. */
    public function package(Site $site, PackageBuilder $builder)
    {
        $license = PackageBuilder::licenseFor($site);

        try {
            $path = $builder->build($site, $license);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        Activity::log('Wydano paczkę instalacyjną'.($license ? ' z kluczem #'.$license->id : ' (wersja bezpłatna)'), $license, $site->customer, $site);

        return response()->download($path, PackageBuilder::filename($site), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function token(Site $site)
    {
        $token = $site->issueToken();
        Activity::log("Nowy token API dla {$site->domain} (poprzedni przestał działać).", site: $site);

        return redirect()->route('sites.show', $site)->with('new_token', $token);
    }

    public function check(Site $site)
    {
        SiteHealth::check($site);

        return redirect()->route('sites.show', $site)->with('status', 'Sprawdzono witrynę '.$site->domain.'.');
    }

    /** Oddaj do samodzielnej administracji: koniec logowania do panelu CMS i zarządzania kontami z usługi. */
    public function selfAdmin(Site $site)
    {
        $site->forceFill(['self_admin_at' => now()])->save();
        Activity::log("Witryna {$site->domain} oddana do samodzielnej administracji (bez logowania do panelu CMS).", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Witryna oddana do samodzielnej administracji. '.self::pingCms($site));
    }

    /** Cofa oznaczenie w panelu. Dostęp w CMS przywraca tylko administrator witryny. */
    public function cancelSelfAdmin(Site $site)
    {
        $site->forceFill(['self_admin_at' => null])->save();
        Activity::log("Cofnięto oznaczenie samodzielnej administracji {$site->domain} w panelu.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', ! empty($site->last_report['self_admin'])
            ? 'Cofnięto oznaczenie w panelu. CMS nadal blokuje dostęp: przywrócić go może tylko administrator witryny (Licencje i płatności).'
            : 'Cofnięto oznaczenie samodzielnej administracji.');
    }

    /** Przekierowanie do panelu CMS z jednorazowym linkiem logowania administratora. */
    public function adminLogin(Request $request, Site $site)
    {
        if ($site->isSelfAdmin()) {
            return back()->with('error', 'Witryna jest w samodzielnej administracji: usługa nie loguje się do panelu CMS.');
        }
        try {
            $url = AdminLogin::url($site, (string) $request->user()->email, (string) $request->user()->name);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        Activity::log("Logowanie do panelu CMS {$site->domain} jako administrator.", site: $site);

        return redirect()->away($url);
    }

    /** Dane wejścia do wersji demo (strona z loginem i hasłem w CMS). Po zapisie CMS synchronizuje się od razu. */
    public function demo(Request $request, Site $site)
    {
        $data = $request->validate([
            'demo_login' => ['required', 'string', 'max:100', 'regex:/^[^\s:]+$/'],
            'demo_password' => [$site->demo_password_hash ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'demo_bar' => ['nullable', 'string', 'max:120'],
        ], [], ['demo_login' => 'login', 'demo_password' => 'hasło', 'demo_bar' => 'napis paska']);
        $site->demo_bar = trim((string) ($data['demo_bar'] ?? ''));
        $site->setDemoAccess($request->boolean('demo_enabled'), $data['demo_login'], $data['demo_password'] ?? null);
        Activity::log("Wersja demo {$site->domain}: ".($site->demo_enabled ? 'włączona' : 'wyłączona').", login {$site->demo_login}.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Zapisano dane wersji demo. '.self::pingCms($site));
    }

    /** Przedłużenie wersji demo: do dnia, o 7 / 14 dni albo o miesiąc. Mail do klienta i administratora. */
    public function extendDemo(Request $request, Site $site)
    {
        abort_unless($site->demo_login, 404);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['date', '7', '14', 'month'])],
            'demo_until' => ['exclude_unless:mode,date', 'required', 'date', 'after_or_equal:today'],
        ], [], ['demo_until' => 'data ważności']);
        $previous = $site->demo_until?->format('d.m.Y');
        $site->extendDemo($data['mode'], $data['demo_until'] ?? null);
        // Mail wysyła cron (hub:demo-expiry co minutę): sendmail wymaga proc_open, wyłączonego w PHP strony na s89.
        $site->forceFill(['demo_extend_notice' => $previous ?? '-'])->save();
        $until = $site->demo_until->format('d.m.Y');
        Activity::log("Wersja demo {$site->domain} przedłużona do {$until}".($previous ? " (było {$previous})" : '').'.', site: $site);

        $status = "Wersja demo ważna do {$until}. Mail do klienta i administratora pójdzie w ciągu minuty.";
        if (! $site->demo_enabled) {
            $status .= ' Uwaga: logowanie do wersji demo jest wyłączone.';
        }

        return redirect()->route('sites.show', $site)->with('status', $status.' '.self::pingCms($site));
    }

    /**
     * Dane wersji demo i konta w CMS. Domyślnie tylko uzupełnia braki: istniejący login i hasło wersji demo
     * oraz istniejące konta zostają bez zmian. „nowe=1” generuje nowe hasła wszędzie.
     */
    public function generateDemo(Request $request, Site $site)
    {
        if ($site->isSelfAdmin()) {
            return back()->with('error', 'Witryna jest w samodzielnej administracji: usługa nie zakłada kont w CMS.');
        }
        $site->loadMissing('customer');
        $fresh = $request->boolean('nowe');
        $before = collect($site->demo_accounts ?? [])->pluck('role')->all();

        if ($fresh || ! $site->demo_password_hash) {
            $site->setDemoAccess(true, $site->demo_login ?: $site->suggestDemoLogin(), Site::generateDemoPassword());
        } elseif (! $site->demo_enabled) {
            $site->setDemoAccess(true, null, null);
        }
        $roles = $request->has('roles') || $request->boolean('roles_sent')
            ? array_values(array_filter((array) $request->input('roles', []), 'is_string'))
            : ($site->demo_accounts ? array_column($site->demo_accounts, 'role') : array_keys($site->demoRoles()));
        $site->generateDemoAccounts($roles, $fresh);

        $added = count(array_diff(array_column($site->demo_accounts, 'role'), $before));
        Activity::log("Wersja demo {$site->domain}: ".($fresh ? 'nowe hasła' : 'uzupełniono dane').", kont w CMS: ".count($site->demo_accounts)." (nowych {$added}).", site: $site);
        $status = ($fresh ? 'Wygenerowano nowe hasła wersji demo i kont.' : 'Uzupełniono dane wersji demo'.($added ? " (nowe konta: {$added})" : ' (bez zmian w istniejących danych)').'.').' '.self::pingCms($site);

        $template = $request->integer('mail') ? \App\Models\MailTemplate::find($request->integer('mail')) : null;

        return ($template ? redirect()->route('sites.mail', [$site, $template]) : redirect()->route('sites.show', $site))->with('status', $status);
    }

    /** Wyłącza konta demo w CMS (np. przed uruchomieniem strony). */
    public function disableDemoAccounts(Site $site)
    {
        $site->generateDemoAccounts([]);
        Activity::log("Wersja demo {$site->domain}: wyłączono konta demo w CMS.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Konta demo zostaną wyłączone w CMS. '.self::pingCms($site));
    }

    /** Zestawienie ustawień witryny, modułów i usług (z cenami albo bez, z danymi wersji demo albo bez). */
    public function summary(Request $request, Site $site)
    {
        $site->load(['customer', 'subscriptions.product']);

        return view('sites.summary', [
            'site' => $site,
            'prices' => $request->boolean('ceny', true),
            'access' => $request->boolean('dostep', true),
        ]);
    }

    /** Prosi CMS o natychmiastową synchronizację (podpisany, jednorazowy link). */
    private static function pingCms(Site $site): string
    {
        if (! $site->api_token_hash || ! $site->last_seen_at) {
            return 'CMS pobierze zmianę przy najbliższej synchronizacji.';
        }
        try {
            $response = Http::timeout(15)->acceptJson()->get(AdminLogin::syncUrl($site));
            if ($response->successful() && $response->json('ok')) {
                return 'CMS pobrał zmianę.';
            }

            return 'CMS nie odpowiedział (HTTP '.$response->status().') — zmiana dotrze przy najbliższej synchronizacji.';
        } catch (\Throwable) {
            return 'Brak połączenia z CMS — zmiana dotrze przy najbliższej synchronizacji.';
        }
    }

    private function validated(Request $request, ?Site $site = null): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'name' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255'],
            'hosting' => ['required', Rule::in(array_keys(Site::HOSTING))],
            'server' => ['nullable', 'string', 'max:50'],
            'path' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['bip_enabled'] = $request->boolean('bip_enabled');
        $data['permanent'] = $request->boolean('permanent');
        $data['domain'] = LicenseIssuer::normalizeDomain($data['domain']);
        $request->merge(['domain' => $data['domain']]);
        $request->validate(['domain' => [Rule::unique('sites', 'domain')->ignore($site?->id)]], ['domain.unique' => 'Ta domena jest już w rejestrze witryn.']);

        return $data;
    }
}
