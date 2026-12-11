<?php

namespace App\Models;

use App\Hub\Tickets\HtmlSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Wiadomość w zgłoszeniu: incoming (od klienta), reply (nasza odpowiedź), auto (potwierdzenie), note (notatka wewnętrzna). */
class TicketMessage extends Model
{
    public const DELIVERY = [
        'queued' => ['W kolejce do wysłania', 'dot-warn'],
        'sent' => ['Wysłana', 'dot-ok'],
        'failed' => ['Błąd wysyłki', 'dot-danger'],
    ];

    protected $fillable = ['ticket_id', 'type', 'user_id', 'from_email', 'from_name', 'to_email', 'cc', 'subject', 'body', 'body_html',
        'message_id', 'in_reply_to', 'references', 'delivery', 'attempts', 'error', 'sent_at', 'created_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function isOutgoing(): bool
    {
        return in_array($this->type, ['reply', 'auto'], true);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'incoming' => $this->from_name ?: $this->from_email ?: 'Klient',
            'reply' => 'Odpowiedź: '.($this->user?->name ?? 'zespół'),
            'auto' => 'Potwierdzenie automatyczne',
            'note' => 'Notatka wewnętrzna: '.($this->user?->name ?? 'zespół'),
            default => $this->type,
        };
    }

    /** Oczyszczony HTML do wyświetlenia: [nowa część, cytat albo null]; null, gdy wiadomość jest tylko tekstem. */
    public function htmlParts(): ?array
    {
        if (trim((string) $this->body_html) === '') {
            return null;
        }

        return HtmlSanitizer::split((string) $this->body_html, $this->type === 'incoming');
    }

    /** Treść bez cytatu poprzednich wiadomości: [nowa część, cytat albo null]. */
    public function splitQuote(): array
    {
        $lines = preg_split('/\R/', (string) $this->body);
        foreach ($lines as $i => $line) {
            $t = trim($line);
            $isMarker = preg_match('/^(W dniu|On) .{5,200}(napisał|napisała|napisał\(a\)|wrote)( \(a\))?:$/iu', $t)
                || preg_match('/^-{2,}\s*(Original Message|Wiadomość oryginalna|Oryginalna wiadomość)\s*-{2,}$/iu', $t)
                || preg_match('/^(From|Od):\s.+/u', $t) && $i > 0 && trim($lines[$i - 1] ?? '') === ''
                    && preg_match('/^(Sent|Wysłano|Date|Data):/u', trim($lines[$i + 1] ?? ''));
            $quotedRest = $t !== '' && str_starts_with($t, '>')
                && collect(array_slice($lines, $i))->filter(fn ($l) => trim($l) !== '')->every(fn ($l) => str_starts_with(trim($l), '>'));
            if ($i > 0 && ($isMarker || $quotedRest)) {
                return [rtrim(implode("\n", array_slice($lines, 0, $i))), implode("\n", array_slice($lines, $i))];
            }
        }

        return [rtrim((string) $this->body), null];
    }
}
