<?php

namespace App\Hub;

use App\Licensing\LicenseIssuer;
use App\Licensing\LicenseSigner;
use App\Models\Activity;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\Site;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Zamówienia za usługi witryn. Opłacenie:
 *  - odnowienie usługi przesuwa expires_on o okres produktu (od dziś albo od końca, jeśli jeszcze trwa),
 *  - nowy produkt zakłada usługę witryny,
 *  - wersja płatna SektorCMS (produkt typu edition) dostaje świeży klucz WCMS z nowym terminem — CMS pobiera
 *    go sam przy synchronizacji, więc klient niczego nie wkleja.
 */
class OrderService
{
    public function __construct(private readonly LicenseIssuer $issuer) {}

    /**
     * @param  list<Subscription|Product>  $lines  usługi do odnowienia albo produkty do kupienia
     */
    public function create(Site|Service $owner, array $lines, string $source = 'panel', ?string $notes = null): Order
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Zamówienie bez pozycji.');
        }

        return DB::transaction(function () use ($owner, $lines, $source, $notes) {
            $order = Order::create([
                'customer_id' => $owner->customer_id,
                'site_id' => $owner instanceof Site ? $owner->id : null,
                'service_id' => $owner instanceof Service ? $owner->id : null,
                'source' => $source,
                'due_on' => today()->addDays((int) config('hub.payment_days')),
                'notes' => $notes,
            ]);

            foreach ($lines as $line) {
                $product = $line instanceof Subscription ? $line->product : $line;
                $price = $line instanceof Subscription ? $line->unitPrice() : $product->price_net;
                if ($price === null) {
                    throw new InvalidArgumentException("„{$product->name}” nie ma jeszcze ceny — uzupełnij cennik.");
                }

                $order->items()->create([
                    'product_id' => $product->id,
                    'subscription_id' => $line instanceof Subscription ? $line->id : null,
                    'description' => $this->describe($product, $line instanceof Subscription ? $line : null),
                    'quantity' => 1,
                    'unit_net' => $price,
                    'vat_rate' => $product->vat_rate,
                ]);
            }

            $order->recalculate();
            $what = $owner instanceof Site ? $owner->domain : $owner->label();
            Activity::log("Zamówienie {$order->number} dla {$what}: {$order->grossLabel()} brutto (".Order::SOURCES[$source].').', order: $order);

            return $order;
        });
    }

    public function markPaid(Order $order, string $method, ?string $invoiceNumber = null, ?\DateTimeInterface $paidAt = null): void
    {
        if ($order->status === 'paid') {
            return;
        }
        if ($order->status === 'cancelled') {
            throw new InvalidArgumentException('Anulowanego zamówienia nie można opłacić.');
        }

        DB::transaction(function () use ($order, $method, $invoiceNumber, $paidAt) {
            $order->forceFill([
                'status' => 'paid',
                'payment_method' => $method,
                'paid_at' => $paidAt ?? now(),
                'invoice_number' => $invoiceNumber ?: $order->invoice_number,
            ])->save();

            foreach ($order->items()->with('product', 'subscription')->get() as $item) {
                $sub = $item->subscription;
                if ($sub === null && $item->product && ($order->site_id || $order->service_id)) {
                    $sub = Subscription::create([
                        'site_id' => $order->site_id,
                        'service_id' => $order->site_id ? null : $order->service_id,
                        'product_id' => $item->product_id,
                        'starts_on' => today(),
                        'expires_on' => $item->product->isRecurring() ? today()->addMonthsNoOverflow($item->product->periodMonths()) : null,
                    ]);
                    $item->forceFill(['subscription_id' => $sub->id])->save();
                } elseif ($sub && $sub->product->isRecurring()) {
                    $from = $sub->expires_on && $sub->expires_on->gte(today()) ? $sub->expires_on : today();
                    $sub->forceFill([
                        'expires_on' => $from->copy()->addMonthsNoOverflow($sub->product->periodMonths()),
                        'cancelled_at' => null,
                    ])->save();
                }

                if ($sub) {
                    $this->syncEditionLicense($sub->fresh(['product', 'site.customer', 'license']));
                }
            }

            Activity::log("Zamówienie {$order->number} opłacone (".(Order::METHODS[$method] ?? $method).').', order: $order);
        });

        // Faktura po opłaceniu — błąd (np. brak danych sprzedawcy, Fakturownia nie odpowiada) nie cofa płatności.
        if (config('hub.invoices_auto') && ! $order->fresh()->invoice_number && (Invoicing::fakturowniaConfigured() || Invoicing::sellerConfigured())) {
            try {
                Invoicing::issue($order->fresh());
            } catch (\Throwable $e) {
                Activity::log("Faktura do {$order->number} nie powstała: ".$e->getMessage(), order: $order);
            }
        }
    }

    public function cancel(Order $order): void
    {
        if ($order->status !== 'pending') {
            throw new InvalidArgumentException('Anulować można tylko zamówienie do zapłaty.');
        }
        $order->forceFill(['status' => 'cancelled'])->save();
        Activity::log("Zamówienie {$order->number} anulowane.", order: $order);
    }

    /** Usługa „wersja płatna SektorCMS” → aktualny klucz WCMS dla domeny witryny z terminem usługi. */
    public function syncEditionLicense(Subscription $sub): void
    {
        if ($sub->product->type !== 'edition' || ! $sub->site_id || ! app(LicenseSigner::class)->configured()) {
            return;
        }

        $data = [
            'domain' => $sub->site->domain,
            'edition' => $sub->product->feature ?: 'standard',
            'expires_on' => $sub->expires_on?->toDateString(),
            'note' => 'Usługa #'.$sub->id,
        ];

        $current = $sub->license;
        if ($current && $current->isCurrent()
            && $current->expires_on?->toDateString() === $data['expires_on']
            && $current->edition === $data['edition'] && $current->domain === $sub->site->domain) {
            return;
        }

        $license = $current && $current->isCurrent()
            ? $this->issuer->renew($current, $data)
            : $this->issuer->issue($sub->site->customer, $data);

        $sub->forceFill(['license_id' => $license->id])->save();
    }

    private function describe(Product $product, ?Subscription $sub): string
    {
        if ($sub && $product->isRecurring()) {
            $from = $sub->expires_on && $sub->expires_on->gte(today()) ? $sub->expires_on : today();

            return $product->name.' — odnowienie do '.$from->copy()->addMonthsNoOverflow($product->periodMonths())->format('d.m.Y');
        }

        return $product->name.($product->isRecurring() ? ' ('.$product->periodLabel().')' : '');
    }
}
