<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'email', 'contact_person', 'nip', 'address', 'notes', 'helpdesk_code'];

    protected function casts(): array
    {
        return ['helpdesk' => 'array', 'helpdesk_synced_at' => 'datetime'];
    }

    /** Liczba otwartych zgłoszeń w helpdesku (z ostatniej synchronizacji). */
    public function openTickets(): int
    {
        return (int) ($this->helpdesk['open_count'] ?? 0);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('name');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->latest('last_message_at')->latest('id');
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class)->latest('issued_on')->latest('id');
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class)->orderBy('name');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('id');
    }

    /** Maile z panelu (kampanie masowe), najnowsze najpierw. */
    public function mails(): HasMany
    {
        return $this->hasMany(MailCampaignRecipient::class)->latest('id');
    }
}
