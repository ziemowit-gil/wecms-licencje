<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Zgłoszenie w helpdesku: wątek wiadomości ze skrzynki pomocy, przypisany do klienta, witryny albo usługi. */
class Ticket extends Model
{
    /** Stan => [etykieta, klasa kropki]. Otwarte = czeka na nas, czekające = czeka na klienta. */
    public const STATUSES = [
        'open' => ['Otwarte', 'dot-danger'],
        'pending' => ['Czeka na klienta', 'dot-warn'],
        'closed' => ['Zamknięte', 'dot-muted'],
    ];

    protected $fillable = ['subject', 'status', 'customer_id', 'site_id', 'service_id', 'subscription_id', 'requester_email', 'requester_name', 'last_message_at', 'closed_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', 'closed');
    }

    /** Numer w temacie maila: [#123]. */
    public function tag(): string
    {
        return '[#'.$this->id.']';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusDot(): string
    {
        return self::STATUSES[$this->status][1] ?? 'dot-muted';
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->closed_at = $status === 'closed' ? ($this->closed_at ?? now()) : null;
        $this->save();
    }
}
