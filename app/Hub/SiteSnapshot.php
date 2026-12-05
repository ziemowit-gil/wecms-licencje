<?php

namespace App\Hub;

use App\Licensing\LicenseSigner;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;

/** Co widzi CMS po synchronizacji: usługi, płatności do zrobienia, cennik i klucze do zastosowania. */
final class SiteSnapshot
{
    public static function for(Site $site): array
    {
        $site->load(['customer', 'subscriptions.product', 'subscriptions.license']);

        $subs = $site->subscriptions->whereNull('cancelled_at')->sortBy('product.sort')->values();

        $edition = $subs->first(fn (Subscription $s) => $s->product->type === 'edition' && $s->isValid() && $s->license?->isCurrent());

        $moduleKeys = [];
        foreach ($subs as $s) {
            if ($s->product->type === 'module' && $s->module_key && $s->isValid()) {
                $moduleKeys[$s->product->feature] = $s->module_key;
            }
        }

        return [
            'site' => [
                'name' => $site->name,
                'domain' => $site->domain,
                'customer' => $site->customer->name,
                'hosting' => $site->hosting,
                'hosting_label' => $site->hostingLabel(),
            ],
            'subscriptions' => $subs->map(fn (Subscription $s) => [
                'id' => $s->id,
                'product' => $s->product->code,
                'name' => $s->product->name,
                'type' => $s->product->type,
                'type_label' => $s->product->typeLabel(),
                'feature' => $s->product->feature,
                'plan' => $s->product->plan,
                'starts_on' => $s->starts_on?->toDateString(),
                'expires_on' => $s->expires_on?->toDateString(),
                'status' => $s->status(),
                'status_label' => $s->statusLabel(),
                'price' => $s->product->isRecurring() ? $s->priceLabel().' / '.$s->product->periodLabel() : null,
                'renewable' => $s->product->isRecurring() && $s->unitPrice() !== null,
            ])->all(),
            'orders' => Order::where('site_id', $site->id)->pending()->with('items')->latest('id')->get()
                ->map(fn (Order $o) => [
                    'number' => $o->number,
                    'total_gross' => $o->grossLabel(),
                    'due_on' => $o->due_on?->toDateString(),
                    'overdue' => $o->isOverdue(),
                    'items' => $o->items->pluck('description')->all(),
                    'pay_url' => $o->payUrl(),
                ])->all(),
            'catalog' => Product::where('active', true)->where('orderable', true)->orderBy('sort')->get()
                ->reject(fn (Product $p) => $p->isRecurring() && $subs->contains(fn ($s) => $s->product_id === $p->id))
                ->map(fn (Product $p) => [
                    'code' => $p->code,
                    'name' => $p->name,
                    'type_label' => $p->typeLabel(),
                    'description' => $p->description,
                    'price' => $p->priceLabel(),
                    'orderable' => $p->price_net !== null,
                ])->values()->all(),
            'license' => $edition ? [
                'key' => $edition->license->license_key,
                'edition' => $edition->license->edition,
                'expires_on' => $edition->expires_on?->toDateString(),
                'public_key' => app(LicenseSigner::class)->publicKeyPem(),
            ] : null,
            'module_keys' => $moduleKeys,
            // Funkcje włączane w panelu przy witrynie (nie z cennika): BIP podmiotu.
            'features' => ['bip' => (bool) $site->bip_enabled],
            // Wersja demo: strona z loginem i hasłem w CMS (zamiast HTTP Basic); brak klucza = dane z .env CMS.
            'demo' => $site->demoForCms(),
            // Samodzielna administracja: CMS ją włącza i od tej chwili nie przyjmuje logowania z usługi ani kont.
            'self_admin' => $site->self_admin_at !== null,
            'contact_email' => config('hub.contact_email') ?: null,
            'synced_at' => now()->toIso8601String(),
        ];
    }
}
