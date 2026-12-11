<?php

namespace App\Console\Commands;

use App\Hub\Tickets\Outbox;
use Illuminate\Console\Command;

/** Z crona: odpowiedzi helpdesku czekające w kolejce (PHP strony na s89 nie wysyła poczty). */
class HelpdeskSend extends Command
{
    protected $signature = 'hub:helpdesk-send {--limit=20 : Ile wiadomości w partii}';

    protected $description = 'Wysyła odpowiedzi helpdesku z kolejki';

    public function handle(): int
    {
        if (! config('helpdesk.send_enabled')) {
            $this->line('Wysyłka odpowiedzi helpdesku wyłączona (HELPDESK_SEND_ENABLED=false), wiadomości czekają w kolejce.');

            return self::SUCCESS;
        }
        $n = Outbox::sendBatch((int) $this->option('limit'));
        $this->line($n ? "Obsłużono wiadomości: {$n}." : 'Brak wiadomości do wysłania.');

        return self::SUCCESS;
    }
}
