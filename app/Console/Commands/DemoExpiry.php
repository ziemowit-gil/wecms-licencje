<?php

namespace App\Console\Commands;

use App\Hub\DemoNotifier;
use App\Models\Activity;
use App\Models\Site;
use Illuminate\Console\Command;

/** Wersje demo po terminie: jeden mail do administratora i klienta. CMS sam pokazuje „Demo straciło ważność” (dostaje datę). */
class DemoExpiry extends Command
{
    protected $signature = 'hub:demo-expiry';

    protected $description = 'Maile o przedłużeniu i wygaśnięciu wersji demo';

    public function handle(): int
    {
        foreach (Site::with('customer')->whereNotNull('demo_extend_notice')->whereNotNull('demo_until')->get() as $site) {
            $previous = $site->demo_extend_notice === '-' ? null : $site->demo_extend_notice;
            $site->forceFill(['demo_extend_notice' => null])->save();
            $sent = DemoNotifier::extended($site, $previous);
            Activity::log("Mail o przedłużeniu wersji demo {$site->domain} do {$site->demo_until->format('d.m.Y')}: ".($sent ? implode(', ', $sent) : 'nie wysłano').'.', site: $site);
            $this->line("{$site->domain} (przedłużenie): ".implode(', ', $sent));
        }

        // Mail o wygaśnięciu nie w nocy: od 8:00.
        if (now()->hour < 8) {
            return self::SUCCESS;
        }

        $sites = Site::with('customer')->where('demo_enabled', true)->whereNotNull('demo_until')
            ->whereDate('demo_until', '<', today())->whereNull('demo_expired_notified_at')->get();

        foreach ($sites as $site) {
            $sent = DemoNotifier::expired($site);
            $site->forceFill(['demo_expired_notified_at' => now()])->save();
            Activity::log("Wersja demo {$site->domain} straciła ważność ({$site->demo_until->format('d.m.Y')}). Mail: ".($sent ? implode(', ', $sent) : 'nie wysłano').'.', site: $site);
            $this->line("{$site->domain}: ".implode(', ', $sent));
        }

        return self::SUCCESS;
    }
}
