<?php

namespace App\Models;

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

    protected $hidden = ['api_token_hash'];

    protected function casts(): array
    {
        return ['bip_enabled' => 'boolean', 'last_seen_at' => 'datetime', 'last_report' => 'array', 'health' => 'array', 'health_checked_at' => 'datetime'];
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
        return \App\Hub\SiteHealth::issues($this);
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
            'stale' => 'Brak kontaktu od '.$this->last_seen_at?->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE),
        ][$this->connectionState()];
    }
}
