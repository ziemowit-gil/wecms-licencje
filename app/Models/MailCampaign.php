<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Masowa wysyłka maila z szablonu do klientów z filtra albo zaznaczonych (App\Hub\Campaigns). */
class MailCampaign extends Model
{
    public const STATUSES = ['sending' => 'W trakcie wysyłki', 'done' => 'Zakończona'];

    protected $fillable = ['mail_template_id', 'template_name', 'user_id', 'filters', 'scope', 'per_site', 'with_footer', 'status', 'total', 'sent', 'skipped', 'failed', 'finished_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'with_footer' => 'boolean', 'finished_at' => 'datetime'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MailTemplate::class, 'mail_template_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MailCampaignRecipient::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Odbiorcy czekający na wysyłkę. */
    public function pendingCount(): int
    {
        return $this->recipients()->where('status', 'pending')->count();
    }
}
