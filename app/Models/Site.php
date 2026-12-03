<?php

namespace App\Models;

use App\Hub\SiteHealth;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Instalacja weCMS (witryna klienta). Łączy się z usługą tokenem API (w bazie tylko skrót). */
class Site extends Model
{
    public const HOSTING = [
        'own' => 'U nas (serwer FEER)',
        'client' => 'U klienta',
    ];

    protected $fillable = ['customer_id', 'name', 'domain', 'hosting', 'server', 'path', 'branch', 'notes', 'bip_enabled'];

    protected $hidden = ['api_token_hash', 'demo_password', 'demo_password_hash'];

    protected function casts(): array
    {
        return ['bip_enabled' => 'boolean', 'demo_enabled' => 'boolean', 'demo_password' => 'encrypted', 'last_seen_at' => 'datetime', 'last_report' => 'array', 'health' => 'array', 'health_checked_at' => 'datetime'];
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
        if ($password !== null && $password !== '') {
            $this->demo_password = $password;
            $this->demo_password_hash = password_hash($password, PASSWORD_BCRYPT);
        }
        $this->save();
    }

    /** Proponowany login demo z domeny (wecms-pietrus.feer.org.pl → pietrus), awaryjnie z nazwy klienta. */
    public function suggestDemoLogin(): string
    {
        $label = strtolower(explode('.', preg_replace('/^www\./i', '', (string) $this->domain))[0] ?? '');
        $label = preg_replace(['/^wecms-/', '/-(dev|demo|test)$/'], '', $label);
        $login = \Illuminate\Support\Str::slug($label);
        if ($login === '') {
            $login = \Illuminate\Support\Str::slug((string) $this->customer?->name);
        }

        return $login !== '' ? \Illuminate\Support\Str::limit($login, 30, '') : 'demo';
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

    /** Wersja demo w CMS: null = usługa nic nie ustawia (CMS bierze dane z .env). */
    public function demoForCms(): ?array
    {
        if (! $this->demo_login) {
            return null;
        }

        return [
            'enabled' => $this->demo_enabled && $this->demo_password_hash !== null,
            'login' => $this->demo_login,
            'password_hash' => $this->demo_password_hash,
        ];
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
