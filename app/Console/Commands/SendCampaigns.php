<?php

namespace App\Console\Commands;

use App\Hub\Campaigns;
use Illuminate\Console\Command;

/** Co minutę: następna partia maili z masowych wysyłek (HUB_CAMPAIGN_BATCH, domyślnie 20). */
class SendCampaigns extends Command
{
    protected $signature = 'hub:campaigns {--limit= : Ile maili w tej partii}';

    protected $description = 'Wysyła następną partię maili z masowych wysyłek do klientów';

    public function handle(): int
    {
        $n = Campaigns::sendBatch(limit: $this->option('limit') ? (int) $this->option('limit') : null);
        $this->line($n ? "Obsłużono maili: {$n}." : 'Brak maili do wysłania.');

        return self::SUCCESS;
    }
}
