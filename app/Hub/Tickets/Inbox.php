<?php

namespace App\Hub\Tickets;

use App\Models\Ticket;
use App\Models\TicketMessage;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pobieranie poczty helpdesku: nowa wiadomość zakłada zgłoszenie, odpowiedź (In-Reply-To/References,
 * numer [#123] w temacie albo „Re:” do otwartego zgłoszenia tego nadawcy) dopisuje się do istniejącego.
 */
final class Inbox
{
    /**
     * Pierwsze uruchomienie bez $since tylko zapamiętuje ostatni UID (nie importuje starej poczty).
     *
     * @return array{created: int, appended: int, skipped: int, baseline: bool}
     */
    public static function fetch(Mailbox $mailbox, ?DateTimeInterface $since = null, ?int $limit = null): array
    {
        $folder = (string) config('helpdesk.imap.folder', 'INBOX');
        $state = DB::table('helpdesk_mailbox_state')->where('folder', $folder)->first();
        $validity = $mailbox->uidValidity();
        $result = ['created' => 0, 'appended' => 0, 'skipped' => 0, 'baseline' => false];
        $save = fn (array $values) => DB::table('helpdesk_mailbox_state')->updateOrInsert(['folder' => $folder], $values + ['updated_at' => now()]);

        if (! $state || (int) $state->uidvalidity !== $validity) {
            if ($since === null) {
                $save(['uidvalidity' => $validity, 'last_uid' => $mailbox->lastUid(), 'fetched_at' => now(), 'last_error' => null, 'created_at' => now()]);
                $result['baseline'] = true;

                return $result;
            }
            $uids = $mailbox->uidsSince($since);
            $lastUid = 0;
        } else {
            $lastUid = (int) $state->last_uid;
            $uids = $since ? array_values(array_filter($mailbox->uidsSince($since), fn ($u) => $u > $lastUid)) : $mailbox->uidsAfter($lastUid);
        }

        foreach (array_slice($uids, 0, $limit ?? max(1, (int) config('helpdesk.imap.batch', 30))) as $uid) {
            try {
                $outcome = self::import($mailbox->raw($uid));
                $result[$outcome]++;
                $mailbox->markSeen($uid);
            } catch (Throwable $e) {
                // Uszkodzonej wiadomości nie pobieramy w kółko: zostaje w skrzynce, w dzienniku jest UID.
                Log::warning("Helpdesk: wiadomość UID {$uid} pominięta: {$e->getMessage()}");
                $result['skipped']++;
            }
            $lastUid = max($lastUid, $uid);
            $save(['uidvalidity' => $validity, 'last_uid' => $lastUid]);
        }
        $save(['uidvalidity' => $validity, 'last_uid' => $lastUid, 'fetched_at' => now(), 'last_error' => null]);

        return $result;
    }

    /** @return 'created'|'appended'|'skipped' */
    public static function import(string $raw): string
    {
        $mail = MimeMessage::parse($raw);
        $messageId = $mail->messageId();
        if ($messageId && TicketMessage::where('message_id', $messageId)->exists()) {
            return 'skipped';
        }
        $from = $mail->from();
        $own = strtolower((string) config('helpdesk.address'));
        if ($from['email'] === '' || ($own !== '' && $from['email'] === $own)) {
            return 'skipped';
        }

        return DB::transaction(function () use ($mail, $from, $messageId, $raw) {
            $ticket = self::thread($mail, $from['email']);
            $created = $ticket === null;
            if ($created) {
                $match = CustomerMatcher::match($from['email']);
                $ticket = Ticket::create([
                    'subject' => Str::limit($mail->subject() !== '' ? $mail->subject() : '(bez tematu)', 250, '…'),
                    'status' => 'open',
                    'customer_id' => $match['customer']?->id,
                    'site_id' => $match['site']?->id,
                    'requester_email' => $from['email'],
                    'requester_name' => $from['name'] ? Str::limit($from['name'], 250, '') : null,
                ]);
            } elseif ($ticket->status !== 'open') {
                $ticket->setStatus('open');
            }

            $cc = collect(MimeMessage::addresses((string) $mail->header('cc')))->pluck('email')->implode(', ');
            $message = $ticket->messages()->create([
                'type' => 'incoming',
                'from_email' => $from['email'],
                'from_name' => $from['name'] ? Str::limit($from['name'], 250, '') : null,
                'to_email' => Str::limit((string) (MimeMessage::addresses((string) $mail->header('to'))[0]['email'] ?? ''), 250, ''),
                'cc' => $cc !== '' ? $cc : null,
                'subject' => Str::limit($mail->subject(), 250, '…'),
                'body' => $mail->text !== '' ? $mail->text : '(wiadomość bez treści)',
                'body_html' => $mail->html !== '' ? (HtmlSanitizer::forStorage($mail->html) ?: null) : null,
                'message_id' => $messageId ?? 'brak-'.hash('sha256', $raw),
                'in_reply_to' => $mail->referenceIds()[0] ?? null,
                'references' => implode(' ', $mail->referenceIds()) ?: null,
            ]);
            self::storeAttachments($message, $mail->attachments);
            $ticket->forceFill(['last_message_at' => now()])->save();

            if ($created && config('helpdesk.auto_reply') && ! $mail->isAutomated()) {
                Outbox::queueAutoReply($ticket);
            }

            return $created ? 'created' : 'appended';
        });
    }

    /** Istniejące zgłoszenie, do którego należy wiadomość. */
    private static function thread(MimeMessage $mail, string $from): ?Ticket
    {
        $refs = $mail->referenceIds();
        if ($refs) {
            $hit = TicketMessage::whereIn('message_id', $refs)->latest('id')->first();
            if ($hit) {
                return $hit->ticket;
            }
        }

        $subject = $mail->subject();
        if (preg_match('/\[#(\d{1,9})\]/', $subject, $m) && ($ticket = Ticket::find((int) $m[1])) && self::sameSender($ticket, $from)) {
            return $ticket;
        }

        $base = self::baseSubject($subject);
        if ($base !== $subject && $base !== '') {
            return Ticket::where('requester_email', $from)->where('updated_at', '>=', now()->subDays(30))
                ->latest('id')->get()->first(fn (Ticket $t) => self::baseSubject($t->subject) === $base);
        }

        return null;
    }

    /** Numer w temacie przyjmujemy od tego samego nadawcy, jego domeny albo adresu klienta (żeby nikt nie dopisał się do cudzego zgłoszenia). */
    private static function sameSender(Ticket $ticket, string $from): bool
    {
        $domain = fn (?string $e) => strtolower(substr(strrchr((string) $e, '@') ?: '', 1));
        if ($from === $ticket->requester_email || ($ticket->customer && strtolower((string) $ticket->customer->email) === $from)) {
            return true;
        }
        $d = $domain($from);

        return $d !== '' && ! in_array($d, (array) config('helpdesk.free_domains'), true)
            && in_array($d, [$domain($ticket->requester_email), $domain($ticket->customer?->email)], true);
    }

    public static function baseSubject(string $subject): string
    {
        $subject = preg_replace('/\s*\[#\d+\]\s*/', ' ', $subject);
        do {
            $before = $subject;
            $subject = preg_replace('/^\s*(re|odp|aw|fw|fwd|pd|przek|wg)\s*(\[\d+\])?\s*:\s*/iu', '', $subject);
        } while ($subject !== $before);

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $subject)));
    }

    private static function storeAttachments(TicketMessage $message, array $attachments): void
    {
        $max = max(1, (int) config('helpdesk.attachment_max_mb', 15)) * 1048576;
        $skipped = [];
        foreach ($attachments as $a) {
            $name = Str::limit(preg_replace('/[\x00-\x1F\/\\\\]+/', '_', $a['filename']), 200, '');
            if (strlen($a['content']) > $max) {
                $skipped[] = $name;

                continue;
            }
            $path = 'helpdesk/'.$message->ticket_id.'/'.$message->id.'/'.Str::random(8).'-'.(Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'plik')
                .(($ext = strtolower(pathinfo($name, PATHINFO_EXTENSION))) && preg_match('/^[a-z0-9]{1,10}$/', $ext) ? '.'.$ext : '');
            Storage::disk('local')->put($path, $a['content']);
            $message->attachments()->create(['filename' => $name, 'mime' => Str::limit($a['mime'], 120, ''), 'size' => strlen($a['content']), 'path' => $path]);
        }
        if ($skipped) {
            $message->forceFill(['body' => $message->body."\n\n[Pominięte załączniki ponad limit: ".implode(', ', $skipped).']'])->save();
        }
    }
}
