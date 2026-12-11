<?php

namespace App\Models;

use App\Hub\SiteHealth;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Instalacja SektorCMS (witryna klienta). Łączy się z usługą tokenem API (w bazie tylko skrót). */
class Site extends Model
{
    public const HOSTING = [
        'own' => 'U nas (serwer FEER)',
        'client' => 'U klienta',
    ];

    protected $fillable = ['customer_id', 'name', 'domain', 'hosting', 'server', 'path', 'branch', 'notes', 'bip_enabled', 'permanent'];

    protected $hidden = ['api_token_hash', 'demo_password', 'demo_password_hash', 'demo_accounts'];

    /** Role kont demo w CMS: klucz roli => [nazwa, początek adresu e-mail]. „editor” (grupy) pomijamy — wymaga grupy. */
    public const DEMO_ROLES = [
        'admin' => ['Administrator', 'admin'],
        'content_editor' => ['Edytor treści', 'edytor-tresci'],
        'independent_editor' => ['Samodzielny edytor', 'samodzielny-edytor'],
        'coordinator' => ['Koordynator', 'koordynator'],
        'pr_editor' => ['Redaktor PR', 'redaktor-pr'],
        'bip_editor_plus' => ['Edytor BIP+', 'edytor-bip-plus'],
        'bip_editor' => ['Edytor BIP', 'edytor-bip'],
        'newsletter_editor' => ['Redaktor newslettera', 'redaktor-newslettera'],
        'newsletter_publisher' => ['Wydawca newslettera', 'wydawca-newslettera'],
    ];

    protected function casts(): array
    {
        return ['bip_enabled' => 'boolean', 'permanent' => 'boolean', 'demo_enabled' => 'boolean', 'demo_password' => 'encrypted', 'demo_accounts' => 'encrypted:array', 'last_seen_at' => 'datetime', 'last_report' => 'array', 'health' => 'array', 'health_checked_at' => 'datetime', 'self_admin_at' => 'datetime', 'demo_until' => 'date', 'demo_expired_notified_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest('last_message_at')->latest('id');
    }

    /** Nowy token API — zwraca jawną postać (pokazywaną raz), zapisuje tylko skrót. */
    public function issueToken(): string
    {
        $token = 'wch_'.Str::random(40);
        $this->forceFill(['api_token_hash' => hash('sha256', $token), 'token_hint' => substr($token, -4)])->save();

        return $token;
    }

    public static function findByToken(?string $token): ?self
    {
        return $token ? static::where('api_token_hash', hash('sha256', $token))->first() : null;
    }

    /** Problemy instalacji do pokazania na pulpicie (wersja, PHP, kontakt, HTTP, SSL). */
    public function issues(): array
    {
        return SiteHealth::issues($this);
    }

    /** Ustawia dane wejścia do wersji demo (hasło: zaszyfrowane + skrót bcrypt dla CMS). */
    public function setDemoAccess(bool $enabled, ?string $login, ?string $password): void
    {
        $this->demo_enabled = $enabled;
        $this->demo_login = $login !== null && $login !== '' ? $login : $this->demo_login;
        $this->demo_bar ??= 'Wersja demo';
        if ($password !== null && $password !== '') {
            $this->demo_password = $password;
            $this->demo_password_hash = password_hash($password, PASSWORD_BCRYPT);
        }
        $this->save();
    }

    /** Wersja demo włączona i po terminie (ostatni dzień dostępu już minął). */
    public function demoExpired(): bool
    {
        return $this->demo_enabled && $this->demo_until !== null && $this->demo_until->lt(today());
    }

    /** Nowy termin: „date” = podana data, 7 / 14 dni albo miesiąc od późniejszego z: dziś, obecny termin. */
    public function extendDemo(string $mode, ?string $date = null): void
    {
        $base = $this->demo_until && $this->demo_until->gte(today()) ? $this->demo_until->copy() : today();
        $this->demo_until = match ($mode) {
            '7' => $base->addDays(7),
            '14' => $base->addDays(14),
            'month' => $base->addMonthNoOverflow(),
            default => Carbon::parse($date)->startOfDay(),
        };
        $this->demo_expired_notified_at = null;
        $this->save();
    }

    /** Proponowany login demo z domeny (wecms-pietrus.feer.org.pl → pietrus), awaryjnie z nazwy klienta. */
    public function suggestDemoLogin(): string
    {
        $label = strtolower(explode('.', preg_replace('/^www\./i', '', (string) $this->domain))[0] ?? '');
        $label = preg_replace(['/^wecms-/', '/-(dev|demo|test)$/'], '', $label);
        $login = Str::slug($label);
        if ($login === '') {
            $login = Str::slug((string) $this->customer?->name);
        }

        return $login !== '' ? Str::limit($login, 30, '') : 'demo';
    }

    /** Hasło łatwe do przepisania z maila: trzy grupy po 4 znaki, bez mylących znaków (0/o, 1/l/i). */
    public static function generateDemoPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groups = [];
        for ($g = 0; $g < 3; $g++) {
            $chunk = '';
            for ($i = 0; $i < 4; $i++) {
                $chunk .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $groups[] = $chunk;
        }

        return implode('-', $groups);
    }

    /** Role kont demo, które zna ta instalacja (z raportu CMS), w kolejności DEMO_ROLES: klucz => nazwa. */
    public function demoRoles(): array
    {
        $reported = (array) ($this->last_report['roles'] ?? []);
        $roles = [];
        foreach (self::DEMO_ROLES as $key => [$label]) {
            if (! $reported || array_key_exists($key, $reported)) {
                $roles[$key] = (string) ($reported[$key] ?? $label);
            }
        }

        return $roles;
    }

    /**
     * Konta demo dla podanych ról (adresy {rola}@demo.{domena}). Istniejące konta zostają z tym samym hasłem,
     * chyba że $fresh = true. Pusta lista = wyłączenie kont w CMS.
     */
    public function generateDemoAccounts(array $roles, bool $fresh = false): void
    {
        $available = $this->demoRoles();
        $domain = strtolower(preg_replace('/^www\./i', '', (string) $this->domain));
        $existing = collect($this->demo_accounts ?? [])->keyBy('role');
        $accounts = [];
        foreach (array_keys($available) as $role) {
            if (! in_array($role, $roles, true)) {
                continue;
            }
            if (! $fresh && $existing->has($role)) {
                $accounts[] = $existing[$role];

                continue;
            }
            $password = self::generateDemoPassword();
            $accounts[] = [
                'role' => $role,
                'label' => $available[$role],
                'email' => self::DEMO_ROLES[$role][1].'@demo.'.$domain,
                'password' => $password,
                'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            ];
        }
        $this->demo_accounts = $accounts;
        $this->save();
    }

    /** Wersja demo w CMS: null = usługa nic nie ustawia (CMS bierze dane z .env). */
    public function demoForCms(): ?array
    {
        if (! $this->demo_login) {
            return null;
        }

        $demo = [
            'enabled' => $this->demo_enabled && $this->demo_password_hash !== null,
            'login' => $this->demo_login,
            'password_hash' => $this->demo_password_hash,
            // Napis paska na górze strony; pusty = CMS nie pokazuje paska (nadpisuje APP_PREVIEW_BAR z .env).
            'bar' => (string) $this->demo_bar,
            // Ostatni dzień dostępu (Y-m-d) albo null; po nim CMS pokazuje „Demo straciło ważność”.
            'until' => $this->demo_until?->toDateString(),
        ];
        if ($this->demo_accounts !== null) {
            // Bez haseł jawnych: CMS dostaje tylko skróty bcrypt.
            $demo['accounts'] = array_map(fn (array $a) => [
                'email' => $a['email'], 'name' => $a['label'].' (demo)', 'role' => $a['role'], 'password_hash' => $a['password_hash'],
            ], $this->demo_accounts);
        }

        return $demo;
    }

    /** Samodzielna administracja: oddana w panelu albo włączona przez administratora w CMS (raport). */
    public function isSelfAdmin(): bool
    {
        return $this->self_admin_at !== null || ! empty($this->last_report['self_admin']);
    }

    public function hostingLabel(): string
    {
        return self::HOSTING[$this->hosting] ?? $this->hosting;
    }

    /** Połączenie z CMS: connected (sync w ciągu 3 dni) / stale / never / no_token. */
    public function connectionState(): string
    {
        return match (true) {
            $this->api_token_hash === null => 'no_token',
            $this->last_seen_at === null => 'never',
            $this->last_seen_at->gt(now()->subDays(3)) => 'connected',
            default => 'stale',
        };
    }

    public function connectionLabel(): string
    {
        return [
            'no_token' => 'Bez tokenu',
            'never' => 'Jeszcze się nie połączyła',
            'connected' => 'Połączona',
            'stale' => 'Brak kontaktu od '.$this->last_seen_at?->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
        ][$this->connectionState()];
    }
}
