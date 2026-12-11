<?php

namespace App\Models;

use App\Hub\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Płatność (zamówienie) za usługi witryny. Opłacenie przedłuża usługi — patrz App\Hub\OrderService. */
class Order extends Model
{
    public const STATUSES = [
        'pending' => 'Do zapłaty',
        'paid' => 'Opłacone',
        'cancelled' => 'Anulowane',
    ];

    public const METHODS = [
        'transfer' => 'Przelew',
        'p24' => 'Przelewy24',
        'other' => 'Inna',
    ];

    public const SOURCES = [
        'panel' => 'panel usługi',
        'cms' => 'zamówione z CMS',
        'auto' => 'odnowienie automatyczne',
    ];

    protected $fillable = ['customer_id', 'site_id', 'service_id', 'source', 'due_on', 'notes'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_at' => 'datetime', 'reminded_at' => 'datetime', 'invoice_issued_on' => 'date', 'ksef_sent_at' => 'datetime', 'ksef_accepted_at' => 'datetime', 'total_net' => 'integer', 'total_gross' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $order) {
            $order->pay_token ??= Str::random(40);
            $order->number ??= self::nextNumber();
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'ZAM/'.now()->format('Y').'/';
        $last = static::where('number', 'like', $prefix.'%')->orderByDesc('id')->value('number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Domena witryny albo opis usługi dodatkowej, której dotyczy zamówienie. */
    public function ownerLabel(): ?string
    {
        return $this->site?->domain ?? $this->service?->label();
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function recalculate(): void
    {
        $this->load('items');
        $this->total_net = (int) $this->items->sum(fn (OrderItem $i) => $i->netTotal());
        $this->total_gross = (int) $this->items->sum(fn (OrderItem $i) => $i->grossTotal());
        $this->save();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_on !== null && $this->due_on->lt(today());
    }

    public function grossLabel(): string
    {
        return Money::format($this->total_gross);
    }

    public function payUrl(): string
    {
        return route('pay.show', $this->pay_token);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }
}
