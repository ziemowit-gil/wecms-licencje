<?php

namespace App\Hub;

use App\Models\Activity;
use App\Models\Order;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Faktury do płatności. Dwa tryby:
 * - Fakturownia (FAKTUROWNIA_DOMAIN + FAKTUROWNIA_API_TOKEN): faktura powstaje w Fakturowni (tam też KSeF),
 *   zapisujemy jej numer, id i publiczny link;
 * - lokalnie: numer {prefiks}/{n}/{rok} (domyślnie FSP/CMS/{n}/{rok}) i dokument do druku (/platnosc/{token}/dokument/faktura).
 * Faktury lokalne trafiają do KSeF (App\Hub\Ksef\Ksef), gdy KSeF jest skonfigurowany.
 * Proforma zawsze lokalnie (dokument do druku z numerem zamówienia).
 */
final class Invoicing
{
    public static function sellerConfigured(): bool
    {
        return trim((string) config('hub.seller.name')) !== '';
    }

    public static function fakturowniaConfigured(): bool
    {
        return (string) config('hub.fakturownia.domain') !== '' && (string) config('hub.fakturownia.token') !== '';
    }

    public static function hasInvoice(Order $order): bool
    {
        return $order->invoice_issued_on !== null || $order->invoice_external_id !== null;
    }

    /** Wystawia fakturę do opłaconego zamówienia (raz). */
    public static function issue(Order $order): Order
    {
        if ($order->status !== 'paid') {
            throw new RuntimeException('Fakturę wystawiamy po opłaceniu zamówienia.');
        }
        if (self::hasInvoice($order)) {
            return $order;
        }

        if (self::fakturowniaConfigured()) {
            self::issueInFakturownia($order);
        } else {
            if (! self::sellerConfigured()) {
                throw new RuntimeException('Uzupełnij dane sprzedawcy (HUB_SELLER_NAME, HUB_SELLER_ADDRESS, HUB_SELLER_NIP) albo połącz Fakturownię.');
            }
            $order->forceFill([
                'invoice_number' => $order->invoice_number ?: self::nextLocalNumber(),
                'invoice_issued_on' => today(),
            ])->save();
        }

        Activity::log("Faktura {$order->invoice_number} do zamówienia {$order->number}.", order: $order);

        // KSeF: faktura lokalna idzie do KSeF od razu; błąd połączenia → ponowi `hub:ksef`.
        if (! $order->invoice_external_id && Ksef\Ksef::configured()) {
            $order->forceFill(['ksef_status' => 'queued'])->save();
            try {
                Ksef\Ksef::send($order);
            } catch (\Throwable $e) {
                Activity::log("KSeF: faktura {$order->invoice_number} nie została wysłana — ".$e->getMessage(), order: $order);
            }
        }

        return $order;
    }

    /** Prefiks numeru faktury lokalnej (bez numeru i roku), np. FSP/CMS → FSP/CMS/1/2026. */
    public static function localPrefix(): string
    {
        return trim((string) config('hub.invoice_prefix', 'FSP/CMS'), '/ ') ?: 'FSP/CMS';
    }

    public static function nextLocalNumber(): string
    {
        $year = now()->year;
        $prefix = self::localPrefix();
        $max = Order::where('invoice_number', 'like', "{$prefix}/%/{$year}")->pluck('invoice_number')
            ->map(fn ($n) => (int) substr($n, strlen($prefix) + 1, -strlen("/{$year}")))->max() ?? 0;

        return "{$prefix}/".($max + 1)."/{$year}";
    }

    private static function issueInFakturownia(Order $order): void
    {
        $order->loadMissing('items', 'customer');
        $customer = $order->customer;
        [$street, $postCode, $city] = self::splitAddress((string) $customer->address);

        $payload = [
            'api_token' => (string) config('hub.fakturownia.token'),
            'invoice' => array_filter([
                'kind' => 'vat',
                'issue_date' => today()->toDateString(),
                'sell_date' => ($order->paid_at ?? now())->toDateString(),
                'payment_to' => ($order->paid_at ?? now())->toDateString(),
                'payment_type' => $order->payment_method === 'p24' ? 'online' : 'transfer',
                'status' => 'paid',
                'paid' => number_format($order->total_gross / 100, 2, '.', ''),
                'buyer_name' => $customer->name,
                'buyer_tax_no' => $customer->nip,
                'buyer_street' => $street,
                'buyer_post_code' => $postCode,
                'buyer_city' => $city,
                'buyer_email' => $customer->email,
                'description' => 'Zamówienie '.$order->number,
                'positions' => $order->items->map(fn ($i) => [
                    'name' => $i->description,
                    'quantity' => $i->quantity,
                    'tax' => $i->vat_rate,
                    'total_price_gross' => number_format($i->grossTotal() / 100, 2, '.', ''),
                ])->all(),
            ], fn ($v) => $v !== null && $v !== ''),
        ];

        $url = 'https://'.config('hub.fakturownia.domain').'.fakturownia.pl/invoices.json';
        $response = Http::timeout(20)->acceptJson()->post($url, $payload);
        if (! $response->successful() || ! $response->json('id')) {
            throw new RuntimeException('Fakturownia odpowiedziała kodem '.$response->status().': '.mb_substr((string) $response->body(), 0, 200));
        }

        $order->forceFill([
            'invoice_external_id' => (string) $response->json('id'),
            'invoice_number' => (string) $response->json('number'),
            'invoice_issued_on' => today(),
            'invoice_pdf_url' => $response->json('view_url'),
        ])->save();
    }

    /** „ul. Długa 1\n00-001 Warszawa” → [ulica, kod, miasto]. */
    public static function splitAddress(string $address): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $address))));
        foreach ($lines as $i => $line) {
            if (preg_match('/^(\d{2}-\d{3})\s+(.+)$/u', $line, $m)) {
                unset($lines[$i]);

                return [implode(', ', $lines) ?: null, $m[1], $m[2]];
            }
        }

        return [implode(', ', $lines) ?: null, null, null];
    }

    /** Stawka do pokazania: 0 = zwolnienie („zw”). */
    public static function rateLabel(int $rate): string
    {
        return $rate === 0 ? 'zw' : $rate.'%';
    }

    /** Podsumowanie VAT według stawek: [stawka => [netto, vat, brutto]] (grosze). */
    public static function vatSummary(Order $order): array
    {
        $out = [];
        foreach ($order->items as $item) {
            $r = $item->vat_rate;
            $out[$r] ??= [0, 0, 0];
            $out[$r][0] += $item->netTotal();
            $out[$r][2] += $item->grossTotal();
            $out[$r][1] = $out[$r][2] - $out[$r][0];
        }
        ksort($out);

        return $out;
    }
}
