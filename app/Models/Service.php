<?php

namespace App\Models;

use App\Hub\ServiceHealth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Usługa dodatkowa klienta poza SektorCMS, np. Nextcloud. Ma własne opłaty, płatności, zgłoszenia i sprawdzanie działania. */
class Service extends Model
{
    public const KINDS = [
        'nextcloud' => 'Nextcloud',
        'mail' => 'Poczta',
        'hosting' => 'Hosting',
        'other' => 'Inna usługa',
    ];

    protected $fillable = ['customer_id', 'kind', 'name', 'url', 'server', 'path', 'notes', 'monitor'];

    protected function casts(): array
    {
        return ['monitor' => 'boolean', 'health' => 'array', 'health_checked_at' => 'datetime'];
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

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Host z adresu (bez www), np. nc.knc.org.pl. */
    public function host(): string
    {
        $host = (string) parse_url((string) $this->url, PHP_URL_HOST);

        return strtolower(preg_replace('/^www\./i', '', $host));
    }

    /** Krótki opis do list: „Nextcloud — nc.knc.org.pl”. */
    public function label(): string
    {
        return $this->name.($this->host() !== '' ? ' — '.$this->host() : '');
    }

    /** @return list<array{level: string, text: string}> */
    public function issues(): array
    {
        return ServiceHealth::issues($this);
    }
}
