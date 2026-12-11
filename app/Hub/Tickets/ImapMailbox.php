<?php

namespace App\Hub\Tickets;

use IMAP\Connection;
use RuntimeException;

/** Skrzynka przez rozszerzenie PHP imap (jest w php84 na s89). Dane dostępu z config('helpdesk.imap'). */
final class ImapMailbox implements Mailbox
{
    /** @var resource|Connection */
    private $stream;

    private string $mailbox;

    public function __construct(array $config)
    {
        if (! function_exists('imap_open')) {
            throw new RuntimeException('Brak rozszerzenia PHP imap.');
        }
        if (($config['host'] ?? '') === '' || ($config['username'] ?? '') === '') {
            throw new RuntimeException('Skrzynka helpdesku nie jest skonfigurowana (HELPDESK_IMAP_HOST, HELPDESK_IMAP_USERNAME).');
        }
        $flags = '/imap'.match ($config['encryption'] ?? 'ssl') {
            'ssl' => '/ssl',
            'tls' => '/tls',
            default => '/notls',
        }.(($config['validate_cert'] ?? true) ? '' : '/novalidate-cert');
        $server = '{'.$config['host'].':'.(int) ($config['port'] ?? 993).$flags.'}';
        $this->mailbox = $server.imap_utf7_encode((string) ($config['folder'] ?? 'INBOX'));
        $stream = @imap_open($this->mailbox, (string) $config['username'], (string) $config['password'], 0, 1);
        if (! $stream) {
            $error = imap_last_error() ?: 'nieznany błąd';
            imap_errors();
            throw new RuntimeException('Nie udało się połączyć ze skrzynką: '.$error);
        }
        $this->stream = $stream;
    }

    public function uidValidity(): int
    {
        $status = imap_status($this->stream, $this->mailbox, SA_UIDVALIDITY);

        return (int) ($status->uidvalidity ?? 0);
    }

    public function lastUid(): int
    {
        $n = imap_num_msg($this->stream);

        return $n > 0 ? (int) imap_uid($this->stream, $n) : 0;
    }

    public function uidsAfter(int $afterUid): array
    {
        $overview = imap_fetch_overview($this->stream, ($afterUid + 1).':*', FT_UID) ?: [];
        // „N:*” zwraca zawsze co najmniej ostatnią wiadomość, nawet gdy jej UID ≤ N.
        $uids = array_values(array_filter(array_map(fn ($o) => (int) $o->uid, $overview), fn ($u) => $u > $afterUid));
        sort($uids);

        return $uids;
    }

    public function uidsSince(\DateTimeInterface $since): array
    {
        $uids = imap_search($this->stream, 'SINCE "'.$since->format('j-M-Y').'"', SE_UID) ?: [];
        $uids = array_map('intval', $uids);
        sort($uids);

        return $uids;
    }

    public function raw(int $uid): string
    {
        return (string) imap_fetchheader($this->stream, $uid, FT_UID).(string) imap_body($this->stream, $uid, FT_UID | FT_PEEK);
    }

    public function markSeen(int $uid): void
    {
        imap_setflag_full($this->stream, (string) $uid, '\\Seen', ST_UID);
    }

    public function close(): void
    {
        @imap_close($this->stream);
        imap_errors();
        imap_alerts();
    }
}
