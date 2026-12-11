<?php

namespace App\Models;

use App\Hub\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Usługa witryny: licencja modułu, wersja płatna, szablon, hosting. Odnowienie = przesunięcie
 * expires_on po opłaceniu zamówienia. Moduły z osobną licencją (Darowizny) dostają module_key,
 * którym moduł sprawdza licencję w /api/v1/modules/{moduł}/check.
 */
class Subscription extends Model
{
    public const STATUSES = [
        'active' => 'Aktywna',
        'expiring' => 'Wygasa wkrótce',
        'expired' => 'Wygasła',
        'cancelled' => 'Zakończona',
    ];

    protected $fillable = ['site_id', 'service_id', 'product_id', 'starts_on', 'expires_on', 'price_net', 'notes'];

    protected $hidden = ['module_key'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'expires_on' => 'date', 'cancelled_at' => 'datetime', 'price_net' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $sub) {
            $product = $sub->product ?? Product::find($sub->product_id);
            if ($product?->type === 'module' && $sub->module_key === null) {
                $sub->module_key = strtoupper($product->feature ?: 'MOD').'-'.strtoupper(Str::random(24));
            }
        });
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Czego dotyczy opłata: witryna albo usługa dodatkowa. */
    public function owner(): Site|Service|null
    {
        return $this->site_id ? $this->site : $this->service;
    }

    /** Domena witryny albo opis usługi dodatkowej. */
    public function ownerLabel(): string
    {
        return $this->site_id ? (string) $this->site?->domain : (string) $this->service?->label();
    }

    public function ownerUrl(): string
    {
        return $this->site_id ? route('sites.show', $this->site_id) : route('services.show', $this->service_id);
    }

    public function customerId(): ?int
    {
        return $this->site_id ? $this->site?->customer_id : $this->service?->customer_id;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function unitPrice(): ?int
    {
        return $this->price_net ?? $this->product->price_net;
    }

    public function priceLabel(): string
    {
        $price = $this->unitPrice();

        return $price === null ? 'do ustalenia' : Money::format($price).' netto';
    }

    /** Cena brutto w groszach (netto + VAT ze stawki produktu), null = do ustalenia. */
    public function unitGross(): ?int
    {
        $price = $this->unitPrice();

        return $price === null ? null : (int) round($price * (100 + (int) $this->product->vat_rate) / 100);
    }

    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->expires_on !== null && $this->expires_on->lt(today()) => 'expired',
            $this->expires_on !== null && $this->expires_on->lte(today()->addDays((int) config('hub.renewal_days'))) => 'expiring',
            default => 'active',
        };
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status()];
    }

    public function isValid(): bool
    {
        return in_array($this->status(), ['active', 'expiring'], true);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->whereNull('cancelled_at')->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', today()->addDays($days));
    }
}
