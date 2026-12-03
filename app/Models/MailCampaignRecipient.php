<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jeden mail kampanii (klient + witryna). Treść zaszyfrowana w bazie — może zawierać hasła wersji demo. */
class MailCampaignRecipient extends Model
{
    public const STATUSES = ['pending' => 'Czeka', 'sent' => 'Wysłany', 'skipped' => 'Pominięty', 'failed' => 'Błąd'];

    protected $fillable = ['mail_campaign_id', 'customer_id', 'site_id', 'customer_name', 'email', 'subject', 'body', 'html', 'status', 'reason', 'sent_at'];

    protected $hidden = ['body', 'html'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'html' => 'encrypted', 'sent_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MailCampaign::class, 'mail_campaign_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Klasa koloru stanu (te same co w reszcie panelu). */
    public function statusClass(): string
    {
        return ['pending' => 'pending', 'sent' => 'paid', 'skipped' => 'cancelled', 'failed' => 'overdue'][$this->status] ?? 'pending';
    }
}
