<?php

namespace App\Console\Commands;

use App\Hub\Tickets\Inbox;
use App\Hub\Tickets\Mailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Z crona: nowe wiadomości ze skrzynki helpdesku → zgłoszenia. Pierwsze uruchomienie bez --od tylko zapamiętuje stan skrzynki. */
class HelpdeskFetch extends Command
{
    protected $signature = 'hub:helpdesk-fetch {--od= : Pobierz też starsze wiadomości od tej daty (RRRR-MM-DD)} {--limit= : Ile wiadomości najwyżej}';

    protected $description = 'Pobiera pocztę ze skrzynki helpdesku (IMAP) i zakłada zgłoszenia';

    public function handle(): int
    {
        if (! config('helpdesk.fetch_enabled')) {
            $this->line('Pobieranie poczty helpdesku wyłączone (HELPDESK_FETCH_ENABLED=false).');

            return self::SUCCESS;
        }
        $mailbox = null;
        try {
            $mailbox = app(Mailbox::class);
            $since = $this->option('od') ? Carbon::parse($this->option('od'))->startOfDay() : null;
            $r = Inbox::fetch($mailbox, $since, $this->option('limit') ? (int) $this->option('limit') : null);
        } catch (Throwable $e) {
            DB::table('helpdesk_mailbox_state')->updateOrInsert(['folder' => (string) config('helpdesk.imap.folder', 'INBOX')],
                ['last_error' => Str::limit($e->getMessage(), 490), 'updated_at' => now()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $mailbox?->close();
        }
        $this->line($r['baseline']
            ? 'Pierwsze połączenie: zapamiętano stan skrzynki, kolejne wiadomości trafią do helpdesku.'
            : "Nowe zgłoszenia: {$r['created']}, dopisane do istniejących: {$r['appended']}, pominięte: {$r['skipped']}.");

        return self::SUCCESS;
    }
}
