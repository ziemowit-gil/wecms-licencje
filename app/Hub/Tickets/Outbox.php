<?php

namespace App\Hub\Tickets;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Odpowiedzi helpdesku: panel zapisuje je w kolejce (ticket_messages.delivery = queued), a wysyła cron
 * (`hub:helpdesk-send`), bo PHP strony na s89 nie ma proc_open. Nadawca: SMTP skrzynki albo domyślny mailer,
 * Reply-To zawsze na adres helpdesku, wątek trzymają nagłówki In-Reply-To/References i numer [#123] w temacie.
 */
final class Outbox
{
    /** $html: oczyszczony HTML z edytora; wersja tekstowa powstaje z niego. */
    public static function queueReply(Ticket $ticket, string $html, ?User $user): TicketMessage
    {
        return self::queue($ticket, 'reply', MimeMessage::htmlToText($html), $user, $html);
    }

    public static function queueAutoReply(Ticket $ticket): TicketMessage
    {
        $body = "Dzień dobry,\n\notrzymaliśmy Państwa wiadomość i założyliśmy zgłoszenie nr {$ticket->id}.\n"
            ."Odpowiemy najszybciej, jak to możliwe, zwykle w ciągu jednego dnia roboczego.\n\n"
            .'Jeśli chcą Państwo coś dopisać, wystarczy odpowiedzieć na tę wiadomość.';

        return self::queue($ticket, 'auto', $body, null);
    }

    private static function queue(Ticket $ticket, string $type, string $body, ?User $user, ?string $html = null): TicketMessage
    {
        $thread = $ticket->messages()->whereNotNull('message_id')->where('type', '!=', 'note')->pluck('message_id')->all();
        $lastIncoming = $ticket->messages()->where('type', 'incoming')->latest('id')->value('message_id');
        $subject = $ticket->subject;

        return $ticket->messages()->create([
            'type' => $type,
            'user_id' => $user?->id,
            'from_email' => (string) config('helpdesk.address') ?: null,
            'from_name' => (string) config('helpdesk.from_name'),
            'to_email' => $ticket->requester_email,
            'subject' => Str::limit('Re: '.preg_replace('/^\s*(re|odp)\s*:\s*/i', '', $subject).' '.$ticket->tag(), 250, ''),
            'body' => rtrim($body),
            'body_html' => $html,
            'message_id' => 'helpdesk.'.$ticket->id.'.'.Str::lower(Str::random(16)).'@'.self::domain(),
            'in_reply_to' => $lastIncoming,
            'references' => implode(' ', array_slice($thread, -10)) ?: null,
            'delivery' => 'queued',
        ]);
    }

    /** @return int ile wiadomości obsłużono (wysłane + nieudane próby) */
    public static function sendBatch(int $limit = 20): int
    {
        if (! config('helpdesk.send_enabled')) {
            return 0;
        }
        $max = (int) config('helpdesk.send_attempts', 5);
        $messages = TicketMessage::with('ticket.messages')->where('delivery', 'queued')->where('attempts', '<', $max)->orderBy('id')->limit($limit)->get();
        foreach ($messages as $message) {
            try {
                self::send($message);
                $message->forceFill(['delivery' => 'sent', 'sent_at' => now(), 'error' => null, 'attempts' => $message->attempts + 1])->save();
            } catch (Throwable $e) {
                $attempts = $message->attempts + 1;
                $message->forceFill(['attempts' => $attempts, 'error' => Str::limit($e->getMessage(), 490), 'delivery' => $attempts >= $max ? 'failed' : 'queued'])->save();
                Log::warning("Helpdesk: odpowiedź #{$message->id} nie wysłana: {$e->getMessage()}");
            }
        }

        return $messages->count();
    }

    public static function body(TicketMessage $message): string
    {
        $ticket = $message->ticket;
        $text = rtrim($message->body);
        if ($message->type === 'reply' && ($signature = trim((string) config('helpdesk.signature'))) !== '') {
            $text .= "\n\n".$signature;
        }
        $quoted = $ticket->messages->where('type', 'incoming')->where('id', '<', $message->id)->last();
        if ($quoted) {
            [$fresh] = $quoted->splitQuote();
            $lines = array_slice(preg_split('/\R/', $fresh), 0, 40);
            $text .= "\n\n".$quoted->created_at->format('d.m.Y H:i').', '.($quoted->from_name ?: $quoted->from_email)." napisał(a):\n"
                .implode("\n", array_map(fn ($l) => '> '.$l, $lines));
        }

        return $text."\n\n--\nZgłoszenie nr {$ticket->id}. Odpowiadając, prosimy zostawić numer {$ticket->tag()} w temacie.\n";
    }

    /** Wersja HTML maila: treść z edytora, podpis, cytat ostatniej wiadomości klienta, numer zgłoszenia. */
    public static function htmlBody(TicketMessage $message): string
    {
        $ticket = $message->ticket;
        $muted = 'color:#4a4a45';
        $html = $message->body_html ?: HtmlSanitizer::fromPlainText($message->body);
        if ($message->type === 'reply' && ($signature = trim((string) config('helpdesk.signature'))) !== '') {
            $html .= '<p>'.nl2br(e($signature), false).'</p>';
        }
        $quoted = $ticket->messages->where('type', 'incoming')->where('id', '<', $message->id)->last();
        if ($quoted) {
            [$fresh] = $quoted->splitQuote();
            $html .= '<p style="'.$muted.'">'.e($quoted->created_at->format('d.m.Y H:i').', '.($quoted->from_name ?: $quoted->from_email)).' napisał(a):</p>'
                .'<blockquote style="margin:0 0 0 .8em;padding-left:.8em;border-left:3px solid #d6d6d0;'.$muted.'">'
                .nl2br(e(implode("\n", array_slice(preg_split('/\R/', $fresh), 0, 40))), false).'</blockquote>';
        }
        $html .= '<p style="'.$muted.';font-size:13px">Zgłoszenie nr '.$ticket->id.'. Odpowiadając, prosimy zostawić numer '.e($ticket->tag()).' w temacie.</p>';

        return '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><title>'.e($message->subject).'</title></head>'
            .'<body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1a">'.$html.'</body></html>';
    }

    private static function send(TicketMessage $message): void
    {
        $address = (string) config('helpdesk.address');
        $smtp = (array) config('helpdesk.smtp');
        if (($smtp['host'] ?? '') !== '') {
            config(['mail.mailers.helpdesk' => [
                'transport' => 'smtp', 'host' => $smtp['host'], 'port' => $smtp['port'] ?? 587,
                'username' => $smtp['username'] ?? null, 'password' => $smtp['password'] ?? null, 'timeout' => 30,
                'scheme' => (int) ($smtp['port'] ?? 587) === 465 ? 'smtps' : 'smtp',
            ]]);
            Mail::purge('helpdesk');
            $mailer = Mail::mailer('helpdesk');
            $from = $address;
        } else {
            $mailer = Mail::mailer();
            $from = (string) config('mail.from.address');
        }

        $mailer->send([], [], function (Message $m) use ($message, $address, $from) {
            $m->getSymfonyMessage()->text(self::body($message))->html(self::htmlBody($message));
            $m->to($message->to_email)->subject($message->subject)->from($from, (string) config('helpdesk.from_name'));
            if ($address !== '') {
                $m->replyTo($address, (string) config('helpdesk.from_name'));
            }
            $headers = $m->getSymfonyMessage()->getHeaders();
            $headers->addIdHeader('Message-ID', $message->message_id);
            if ($inReplyTo = self::validIds([(string) $message->in_reply_to])) {
                $headers->addIdHeader('In-Reply-To', $inReplyTo);
            }
            if ($references = self::validIds(preg_split('/\s+/', (string) $message->references))) {
                $headers->addIdHeader('References', $references);
            }
            if ($message->type === 'auto') {
                $headers->addTextHeader('Auto-Submitted', 'auto-replied');
            }
        });
    }

    /** Identyfikatory, które przejdą walidację nagłówka (lokalna@domena), reszta jest pomijana. */
    private static function validIds(array $ids): array
    {
        $validator = new EmailValidator;

        return array_values(array_filter($ids, fn ($id) => $id !== '' && $validator->isValid($id, new RFCValidation)));
    }

    private static function domain(): string
    {
        $address = (string) config('helpdesk.address');

        return str_contains($address, '@') ? substr(strrchr($address, '@'), 1) : (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
    }
}
