<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Załącznik wiadomości (dysk prywatny, pobieranie tylko z panelu). */
class TicketAttachment extends Model
{
    protected $fillable = ['ticket_message_id', 'filename', 'mime', 'size', 'path'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class, 'ticket_message_id');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1, ',', ' ').' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
