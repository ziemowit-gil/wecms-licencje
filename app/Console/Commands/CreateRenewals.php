<?php

namespace App\Console\Commands;

use App\Hub\OrderService;
use App\Hub\SystemMail;
use App\Models\Order;
use App\Models\Site;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Codziennie: usługi kończące się w ciągu hub.renewal_days dni dostają zamówienie odnowienia (jedno na witrynę),
 * chyba że już czeka na nie płatność. Bez ceny — pomijamy (do ustalenia ręcznie).
 */
class CreateRenewals extends Command
{
    protected $signature = 'hub:renewals {--dry-run : Tylko pokaż, co by powstało}';

    protected $description = 'Tworzy zamówienia odnowienia usług, które wkrótce się kończą';

    public function handle(OrderService $orders): int
    {
        $subs = Subscription::expiringWithin((int) config('hub.renewal_days'))
            ->where(fn ($q) => $q->whereHas('site', fn ($q) => $q->where('permanent', false))->orWhereNotNull('service_id'))
            ->with('product', 'site.customer', 'service.customer')->get()
            ->filter(fn (Subscription $s) => $s->product->isRecurring() && $s->unitPrice() !== null)
            ->reject(fn (Subscription $s) => Order::pending()->whereHas('items', fn ($q) => $q->where('subscription_id', $s->id))->exists());

        // Jedno zamówienie na witrynę albo usługę dodatkową.
        foreach ($subs->groupBy(fn (Subscription $s) => $s->site_id ? 'site-'.$s->site_id : 'service-'.$s->service_id) as $siteSubs) {
            $site = $siteSubs->first()->owner();
            $label = $siteSubs->first()->ownerLabel();
            $names = $siteSubs->map(fn ($s) => $s->product->name.' (do '.$s->expires_on->format('d.m.Y').')')->implode(', ');

            if ($this->option('dry-run')) {
                $this->line("{$label}: {$names}");

                continue;
            }

            $order = $orders->create($site, $siteSubs->values()->all(), 'auto');
            $this->info("{$order->number} — {$label}: {$order->grossLabel()}");

            if (config('hub.notify_customers') && $site->customer->email) {
                $what = $site instanceof Site ? "usługi witryny {$site->domain} wkrótce się kończą" : "usługa {$label} wkrótce się kończy";
                try {
                    Mail::raw(SystemMail::body(
                        "Dzień dobry,\n\n{$what}: {$names}.\n\n"
                        ."Przygotowaliśmy zamówienie odnowienia {$order->number} na kwotę {$order->grossLabel()} brutto.\n"
                        ."Zapłacić można tutaj: {$order->payUrl()}\n\n"
                        .($site instanceof Site ? "Stan licencji widać też w panelu CMS: System → Licencje i płatności.\n" : '')),
                        fn ($m) => $m->to($site->customer->email)->subject(($site instanceof Site ? 'Odnowienie usług SektorCMS — ' : 'Odnowienie usługi — ').$label)
                    );
                    $order->forceFill(['reminded_at' => now()])->save();
                } catch (Throwable $e) {
                    $this->warn("Nie wysłano e-maila do {$site->customer->email}: {$e->getMessage()}");
                }
            }
        }

        if ($subs->isEmpty()) {
            $this->line('Brak usług do odnowienia.');
        }

        return self::SUCCESS;
    }
}
