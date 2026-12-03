<?php

namespace App\Console\Commands;

use App\Hub\SiteHealth;
use App\Models\Site;
use Illuminate\Console\Command;

class CheckSites extends Command
{
    protected $signature = 'hub:check-sites {--site= : domena jednej witryny}';

    protected $description = 'Sprawdza witryny z zewnątrz (HTTP, czas odpowiedzi, certyfikat SSL)';

    public function handle(): int
    {
        $sites = Site::query()->when($this->option('site'), fn ($q, $d) => $q->where('domain', $d))->get();
        foreach ($sites as $site) {
            $h = SiteHealth::check($site);
            $this->line(sprintf('%-40s %s %s ms SSL do %s%s', $site->domain, $h['http'] ?? '—', $h['ms'] ?? '—',
                $h['ssl_expires_at'] ? date('Y-m-d', strtotime($h['ssl_expires_at'])) : '—', $h['error'] ? ' BŁĄD: '.$h['error'] : ''));
        }

        return self::SUCCESS;
    }
}
