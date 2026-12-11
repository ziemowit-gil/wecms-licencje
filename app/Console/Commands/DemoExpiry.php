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

    protected $description = 'Powiadamia o wersjach demo, które straciły ważność';

    public function handle(): int
    {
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
