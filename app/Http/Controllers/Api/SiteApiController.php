<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Hub\OrderService;
use App\Hub\SiteSnapshot;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * API dla instalacji SektorCMS (moduł „Licencje i płatności” w CMS). Uwierzytelnienie: Authorization: Bearer <token witryny>.
 *
 *  POST /api/v1/sites/sync   {report: {...}} → stan witryny (SiteSnapshot)
 *  POST /api/v1/orders       {product} albo {subscription} → {number, pay_url}
 */
class SiteApiController extends Controller
{
    public function sync(Request $request): JsonResponse
    {
        $site = $this->site($request);

        $report = $request->validate(['report' => ['nullable', 'array']])['report'] ?? [];
        $report = collect($report)->only(['app_url', 'cms_version', 'edition', 'edition_reason', 'modules', 'module_names', 'template', 'site_name', 'demo_gate', 'self_admin', 'roles', 'demo_accounts', 'php', 'laravel', 'branch'])
            ->map(fn ($v) => is_array($v) ? array_slice(array_map('strval', $v), 0, 100) : mb_substr((string) $v, 0, 255))
            ->all();

        $site->forceFill(['last_seen_at' => now(), 'last_report' => $report])->save();

        return response()->json(SiteSnapshot::for($site));
    }

    public function order(Request $request, OrderService $orders): JsonResponse
    {
        $site = $this->site($request);
        $data = $request->validate([
            'product' => ['nullable', 'string', 'max:50'],
            'subscription' => ['nullable', 'integer'],
        ]);

        // Nie mnożymy zamówień: jeśli na tę samą rzecz już czeka płatność, oddajemy ją.
        if (! empty($data['subscription'])) {
            $line = $site->subscriptions()->with('product')->whereKey($data['subscription'])->first();
            abort_if($line === null || ! $line->product->isRecurring(), 404, 'Nie ma takiej usługi.');
            $pending = Order::where('site_id', $site->id)->pending()
                ->whereHas('items', fn ($q) => $q->where('subscription_id', $line->id))->first();
        } elseif (! empty($data['product'])) {
            $line = Product::where('code', $data['product'])->where('active', true)->where('orderable', true)->first();
            abort_if($line === null, 404, 'Nie ma takiego produktu.');
            $pending = Order::where('site_id', $site->id)->pending()
                ->whereHas('items', fn ($q) => $q->where('product_id', $line->id)->whereNull('subscription_id'))->first();
        } else {
            return response()->json(['message' => 'Podaj produkt albo usługę.'], 422);
        }

        if ($pending) {
            return response()->json(['number' => $pending->number, 'pay_url' => $pending->payUrl(), 'existing' => true]);
        }

        try {
            $order = $orders->create($site, [$line], 'cms');
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['number' => $order->number, 'pay_url' => $order->payUrl(), 'existing' => false], 201);
    }

    private function site(Request $request): Site
    {
        $site = Site::findByToken($request->bearerToken());
        abort_if($site === null, 401, 'Nieprawidłowy token witryny.');

        return $site;
    }
}
