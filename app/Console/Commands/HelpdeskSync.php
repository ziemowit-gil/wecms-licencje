<?php

namespace App\Console\Commands;

use App\Hub\Helpdesk;
use Illuminate\Console\Command;
use Throwable;

class HelpdeskSync extends Command
{
    protected $signature = 'hub:helpdesk-sync';

    protected $description = 'Pobiera z helpdesku FreeScout numery klientów i otwarte zgłoszenia';

    public function handle(): int
    {
        if (! Helpdesk::configured()) {
            $this->warn('Helpdesk nie jest skonfigurowany — pomijam.');

            return self::SUCCESS;
        }
        try {
            $r = Helpdesk::sync();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Klienci powiązani z helpdeskiem: {$r['matched']} z {$r['customers']} (w helpdesku {$r['organizations']}).");

        return self::SUCCESS;
    }
}
