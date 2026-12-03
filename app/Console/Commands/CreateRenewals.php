<?php

namespace App\Console\Commands;

use App\Hub\OrderService;
use App\Models\Order;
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
            ->whereHas('site', fn ($q) => $q->where('permanent', false))
            ->with('product', 'site.customer')->get()
            ->filter(fn (Subscription $s) => $s->product->isRecurring() && $s->unitPrice() !== null)
            ->reject(fn (Subscription $s) => Order::pending()->whereHas('items', fn ($q) => $q->where('subscription_id', $s->id))->exists());

        foreach ($subs->groupBy('site_id') as $siteSubs) {
            $site = $siteSubs->first()->site;
            $names = $siteSubs->map(fn ($s) => $s->product->name.' (do '.$s->expires_on->format('d.m.Y').')')->implode(', ');

            if ($this->option('dry-run')) {
                $this->line("{$site->domain}: {$names}");

                continue;
            }

            $order = $orders->create($site, $siteSubs->values()->all(), 'auto');
            $this->info("{$order->number} — {$site->domain}: {$order->grossLabel()}");

            if (config('hub.notify_customers') && $site->customer->email) {
                try {
                    Mail::raw(\App\Hub\SystemMail::body(
                        "Dzień dobry,\n\nusługi witryny {$site->domain} wkrótce się kończą: {$names}.\n\n"
                        ."Przygotowaliśmy zamówienie odnowienia {$order->number} na kwotę {$order->grossLabel()} brutto.\n"
                        ."Zapłacić można tutaj: {$order->payUrl()}\n\n"
                        ."Stan licencji widać też w panelu CMS: System → Licencje i płatności.\n"),
                        fn ($m) => $m->to($site->customer->email)->subject("Odnowienie usług weCMS — {$site->domain}")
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
