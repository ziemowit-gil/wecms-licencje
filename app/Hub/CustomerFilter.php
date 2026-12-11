<?php

namespace App\Hub;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Service;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Filtry listy klientów (mikro-CRM). Filtry witryn (hosting, serwer, edycja, usługa, wygasające, płatności, demo)
 * wybierają klientów, którzy mają choć jedną pasującą witrynę; te same warunki wybierają witryny do maili masowych.
 */
class CustomerFilter
{
    public const KEYS = ['q', 'hosting', 'server', 'edition', 'product', 'expiring', 'payments', 'demo', 'email', 'env', 'extra'];

    /** Przełączniki „Produkcja” / „Demo”: brak = obie. Demo = witryna z włączoną wersją demo. */
    public const ENV = ['prod' => 'Produkcja', 'demo' => 'Demo'];

    public const EDITIONS = ['free' => 'Darmowa', 'paid' => 'Płatna', 'unknown' => 'Nieznana (brak raportu z CMS)'];

    public const PAYMENTS = ['pending' => 'Do zapłaty', 'overdue' => 'Po terminie'];

    public const DEMO = ['on' => 'Włączona', 'off' => 'Ustawiona, wyłączona', 'none' => 'Brak danych demo'];

    public const EMAIL = ['with' => 'Z adresem e-mail', 'without' => 'Bez adresu e-mail'];

    /** @var array<string, string> */
    public array $values;

    public function __construct(array $input)
    {
        $values = [];
        foreach (self::KEYS as $key) {
            $v = trim((string) ($input[$key] ?? ''));
            if ($v !== '') {
                $values[$key] = $v;
            }
        }
        if (isset($values['expiring'])) {
            $days = (int) $values['expiring'];
            $days > 0 && $days <= 3650 ? $values['expiring'] = (string) $days : $unset[] = 'expiring';
        }
        foreach (['extra' => ['any' => ''] + Service::KINDS, 'hosting' => Site::HOSTING, 'edition' => self::EDITIONS, 'payments' => self::PAYMENTS, 'demo' => self::DEMO, 'email' => self::EMAIL, 'env' => self::ENV] as $key => $allowed) {
            if (isset($values[$key]) && ! array_key_exists($values[$key], $allowed)) {
                $unset[] = $key;
            }
        }
        if (isset($values['product']) && ! ctype_digit($values['product'])) {
            $unset[] = 'product';
        }
        foreach ($unset ?? [] as $key) {
            unset($values[$key]);
        }
        $this->values = $values;
    }

    public function get(string $key): string
    {
        return $this->values[$key] ?? '';
    }

    public function active(): bool
    {
        return $this->values !== [];
    }

    /** Czy któryś filtr dotyczy witryn (env osobno: klient bez witryn liczy się jako produkcja). */
    public function hasSiteFilters(): bool
    {
        return array_diff(array_keys($this->values), ['q', 'email', 'env', 'extra']) !== [];
    }

    /** Czy przełącznik („prod” / „demo”) jest włączony. */
    public function envOn(string $env): bool
    {
        return ! isset($this->values['env']) || $this->values['env'] === $env;
    }

    /** Wartość env po kliknięciu przełącznika; null = nie da się wyłączyć ostatniego włączonego. */
    public function envToggled(string $env): ?string
    {
        $other = $env === 'prod' ? 'demo' : 'prod';
        if (! $this->envOn($env)) {
            return '';
        }

        return $this->envOn($other) ? $other : null;
    }

    /** @param Builder|HasMany $q */
    public static function demoSites($q, bool $demo = true)
    {
        return $demo
            ? $q->where('demo_enabled', true)->whereNotNull('demo_login')
            : $q->where(fn ($q) => $q->whereNull('demo_login')->orWhere('demo_enabled', false)->orWhereNull('demo_enabled'));
    }

    public function customers(): Builder
    {
        $search = $this->get('q');

        return Customer::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('nip', 'like', "%{$search}%")
                ->orWhere('contact_person', 'like', "%{$search}%")))
            ->when($this->get('extra') !== '', fn ($q) => $q->whereHas('services', fn ($s) => $s
                ->when($this->get('extra') !== 'any', fn ($s) => $s->where('kind', $this->get('extra')))))
            ->when($this->get('email') === 'with', fn ($q) => $q->whereNotNull('email')->where('email', '!=', ''))
            ->when($this->get('email') === 'without', fn ($q) => $q->where(fn ($q) => $q->whereNull('email')->orWhere('email', '')))
            ->when($this->hasSiteFilters() || $this->get('env') === 'demo', fn ($q) => $q->whereHas('sites', fn ($s) => $this->applyToSites($s)))
            ->when($this->get('env') === 'prod', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('sites', fn ($s) => $this->applyToSites($s))
                ->when(! $this->hasSiteFilters(), fn ($q) => $q->orDoesntHave('sites'))));
    }

    /** Witryny klienta pasujące do filtrów (wszystkie, gdy filtrów witryn brak). */
    public function sitesOf(Customer $customer)
    {
        return $customer->sites()->when($this->hasSiteFilters() || isset($this->values['env']), fn ($q) => $this->applyToSites($q))->get();
    }

    /** @param Builder|HasMany $q */
    public function applyToSites($q)
    {
        $today = today()->toDateString();

        return $q
            ->when($this->get('hosting') !== '', fn ($q) => $q->where('hosting', $this->get('hosting')))
            ->when($this->get('server') !== '', fn ($q) => $q->where('server', $this->get('server')))
            ->when($this->get('edition') === 'free', fn ($q) => $q->where('permanent', false)->where('last_report->edition', 'free'))
            ->when($this->get('edition') === 'paid', fn ($q) => $q->where(fn ($q) => $q->where('permanent', true)
                ->orWhere(fn ($q) => $q->whereNotNull('last_report->edition')->where('last_report->edition', '!=', 'free'))))
            ->when($this->get('edition') === 'unknown', fn ($q) => $q->where('permanent', false)->whereNull('last_report->edition'))
            ->when($this->get('product') !== '', fn ($q) => $q->whereHas('subscriptions', fn ($s) => $s
                ->where('product_id', (int) $this->get('product'))->whereNull('cancelled_at')
                ->where(fn ($s) => $s->whereNull('expires_on')->orWhereDate('expires_on', '>=', $today))))
            ->when($this->get('expiring') !== '', fn ($q) => $q->whereHas('subscriptions', fn ($s) => $s
                ->whereNull('cancelled_at')->whereNotNull('expires_on')
                ->whereDate('expires_on', '>=', $today)
                ->whereDate('expires_on', '<=', today()->addDays((int) $this->get('expiring'))->toDateString())))
            ->when($this->get('payments') !== '', fn ($q) => $q->whereHas('orders', fn ($o) => $o->where('status', 'pending')
                ->when($this->get('payments') === 'overdue', fn ($o) => $o->whereNotNull('due_on')->whereDate('due_on', '<', $today))))
            ->when($this->get('demo') === 'on', fn ($q) => $q->where('demo_enabled', true)->whereNotNull('demo_login'))
            ->when($this->get('demo') === 'off', fn ($q) => $q->whereNotNull('demo_login')->where(fn ($q) => $q->where('demo_enabled', false)->orWhereNull('demo_enabled')))
            ->when($this->get('demo') === 'none', fn ($q) => $q->whereNull('demo_login'))
            ->when($this->get('env') !== '', fn ($q) => self::demoSites($q, $this->get('env') === 'demo'));
    }

    /** Opis filtrów do historii kampanii, np. „hosting: U nas; wygasa w ciągu: 30 dni”. */
    public function describe(): string
    {
        $labels = [];
        foreach ($this->values as $key => $v) {
            $labels[] = match ($key) {
                'q' => "szukaj: {$v}",
                'hosting' => 'hosting: '.Site::HOSTING[$v],
                'server' => "serwer: {$v}",
                'edition' => 'edycja: '.self::EDITIONS[$v],
                'product' => 'usługa: '.(Product::find($v)?->name ?? "#{$v}"),
                'expiring' => "usługa wygasa w ciągu {$v} dni",
                'payments' => 'płatności: '.self::PAYMENTS[$v],
                'demo' => 'wersja demo: '.self::DEMO[$v],
                'email' => self::EMAIL[$v],
                'env' => 'tylko: '.self::ENV[$v],
                'extra' => 'usługa dodatkowa: '.($v === 'any' ? 'dowolna' : Service::KINDS[$v]),
            };
        }

        return $labels ? implode('; ', $labels) : 'bez filtrów (wszyscy klienci)';
    }
}
