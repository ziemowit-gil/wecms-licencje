<?php

namespace App\Models;

use App\Hub\Money;
use Illuminate\Database\Eloquent\Model;

/** Pozycja cennika: wersja płatna SektorCMS, licencja modułu, szablon, hosting albo usługa. */
class Product extends Model
{
    public const TYPES = [
        'edition' => 'Wersja płatna SektorCMS',
        'module' => 'Licencja modułu',
        'template' => 'Szablon',
        'hosting' => 'Hosting',
        'service' => 'Usługa',
    ];

    public const PERIODS = [
        'year' => 'rok',
        'month' => 'miesiąc',
        'once' => 'jednorazowo',
    ];

    protected $fillable = ['code', 'name', 'type', 'feature', 'plan', 'description', 'price_net', 'vat_rate', 'period', 'orderable', 'active', 'sort'];

    protected function casts(): array
    {
        return ['orderable' => 'boolean', 'active' => 'boolean', 'price_net' => 'integer', 'vat_rate' => 'integer'];
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function periodLabel(): string
    {
        return self::PERIODS[$this->period] ?? $this->period;
    }

    public function priceLabel(): string
    {
        if ($this->price_net === null) {
            return 'cena do ustalenia';
        }

        return Money::format($this->price_net).' netto'.($this->period === 'once' ? '' : ' / '.$this->periodLabel());
    }

    /** Cena brutto w groszach (netto + VAT), null = do ustalenia. */
    public function priceGross(): ?int
    {
        return $this->price_net === null ? null : (int) round($this->price_net * (100 + (int) $this->vat_rate) / 100);
    }

    /** Netto z ceny brutto przy stawce VAT (zaokrąglone do grosza). */
    public static function netFromGross(int $gross, int $vatRate): int
    {
        return (int) round($gross * 100 / (100 + $vatRate));
    }

    public function grossLabel(): string
    {
        if ($this->price_net === null) {
            return 'cena do ustalenia';
        }

        return Money::format($this->priceGross()).' brutto'.($this->period === 'once' ? '' : ' / '.$this->periodLabel());
    }

    /** Czy to usługa odnawialna (ma termin ważności). */
    public function isRecurring(): bool
    {
        return $this->period !== 'once';
    }

    public function periodMonths(): int
    {
        return match ($this->period) {
            'year' => 12,
            'month' => 1,
            default => 0,
        };
    }
}
