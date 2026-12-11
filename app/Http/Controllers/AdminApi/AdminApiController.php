<?php

namespace App\Http\Controllers\AdminApi;

use App\Hub\Money;
use App\Hub\OrderService;
use App\Http\Controllers\Controller;
use App\Licensing\LicenseIssuer;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Ukryte API administracyjne usługi — wszystko, co da się zrobić w panelu, plus odczyt kluczy.
 * Trasy: routes/admin_api.php (prefiks ADMIN_API_PREFIX), token: `php artisan hub:admin-token`.
 * Kwoty w API: grosze (pola *_net, *_gross) — w zapisie można też podać „price” jako „1200,50”.
 */
class AdminApiController extends Controller
{
    public function __construct(private readonly OrderService $orders, private readonly LicenseIssuer $issuer) {}

    // ── Pulpit ──────────────────────────────────────────────────────────────

    public function stats(): JsonResponse
    {
        $pending = Order::pending();

        return response()->json([
            'customers' => Customer::count(),
            'sites' => Site::count(),
            'sites_own_hosting' => Site::where('hosting', 'own')->count(),
            'subscriptions_active' => Subscription::current()->get()->filter->isValid()->count(),
            'subscriptions_expiring' => Subscription::expiringWithin((int) config('hub.renewal_days'))->whereDate('expires_on', '>=', today())->count(),
            'orders_pending' => (clone $pending)->count(),
            'orders_pending_gross' => (int) (clone $pending)->sum('total_gross'),
            'orders_overdue' => Order::pending()->whereDate('due_on', '<', today())->count(),
            'paid_this_year_gross' => (int) Order::where('status', 'paid')->whereYear('paid_at', now()->year)->sum('total_gross'),
            'licenses' => collect(array_keys(License::STATUSES))->mapWithKeys(fn ($s) => [$s => License::inStatus($s)->count()]),
            'sites_without_contact' => Site::whereNotNull('api_token_hash')->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subDays(3)))->pluck('domain'),
        ]);
    }

    public function activities(Request $request): JsonResponse
    {
        return response()->json(Activity::with('user:id,name')->latest('id')->limit(min(500, $request->integer('limit', 50)))->get());
    }

    public function runRenewals(Request $request): JsonResponse
    {
        Artisan::call('hub:renewals', $request->boolean('dry_run') ? ['--dry-run' => true] : []);

        return response()->json(['output' => trim(Artisan::output())]);
    }

    // ── Klienci ─────────────────────────────────────────────────────────────

    public function customers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json(Customer::withCount(['sites', 'licenses'])
            ->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('nip', 'like', "%{$q}%")))
            ->orderBy('name')->get());
    }

    public function customer(int $id): JsonResponse
    {
        return response()->json(Customer::with(['sites', 'licenses', 'orders'])->findOrFail($id));
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $c = Customer::create($this->customerData($request));
        $this->log($request, "Dodano klienta {$c->name}.", customer: $c);

        return response()->json($c, 201);
    }

    public function updateCustomer(Request $request, int $id): JsonResponse
    {
        $c = Customer::findOrFail($id);
        $c->update($this->customerData($request, partial: true));
        $this->log($request, "Zmieniono klienta {$c->name}.", customer: $c);

        return response()->json($c);
    }

    public function deleteCustomer(Request $request, int $id): JsonResponse
    {
        $c = Customer::findOrFail($id);
        abort_if($c->sites()->exists() || $c->licenses()->exists() || $c->orders()->exists(), 409, 'Klient ma witryny, klucze albo płatności.');
        $c->delete();
        $this->log($request, "Usunięto klienta {$c->name}.");

        return response()->json(['deleted' => true]);
    }

    private function customerData(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'nip' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    // ── Witryny ─────────────────────────────────────────────────────────────

    public function sites(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json(Site::with('customer:id,name')->withCount('subscriptions')
            ->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('name', 'like', "%{$q}%")->orWhere('domain', 'like', "%{$q}%")))
            ->when($request->query('hosting'), fn ($b, $h) => $b->where('hosting', $h))
            ->when($request->query('server'), fn ($b, $s) => $b->where('server', $s))
            ->when($request->query('customer_id'), fn ($b, $c) => $b->where('customer_id', $c))
            ->orderBy('name')->get()
            ->map(fn (Site $s) => $s->toArray() + ['connection' => $s->connectionState()]));
    }

    public function site(int $id): JsonResponse
    {
        $site = Site::with(['customer', 'subscriptions.product', 'subscriptions.license'])->findOrFail($id);
        $site->subscriptions->each->makeVisible('module_key');

        return response()->json($site->toArray() + [
            'connection' => $site->connectionState(),
            'orders' => Order::where('site_id', $site->id)->with('items')->latest('id')->get(),
        ]);
    }

    public function storeSite(Request $request): JsonResponse
    {
        $data = $this->siteData($request);
        $site = Site::create($data);
        $this->log($request, "Dodano witrynę {$site->domain}.", site: $site);
        $out = $site->toArray();
        if ($request->boolean('issue_token')) {
            $out['api_token'] = $site->issueToken();
        }

        return response()->json($out, 201);
    }

    public function updateSite(Request $request, int $id): JsonResponse
    {
        $site = Site::findOrFail($id);
        $site->update($this->siteData($request, $site));
        $this->log($request, "Zmieniono witrynę {$site->domain}.", site: $site);

        return response()->json($site);
    }

    public function deleteSite(Request $request, int $id): JsonResponse
    {
        $site = Site::findOrFail($id);
        abort_if($site->subscriptions()->exists() || $site->orders()->exists(), 409, 'Witryna ma usługi albo płatności.');
        $site->delete();
        $this->log($request, "Usunięto witrynę {$site->domain}.");

        return response()->json(['deleted' => true]);
    }

    public function siteToken(Request $request, int $id): JsonResponse
    {
        $site = Site::findOrFail($id);
        $token = $site->issueToken();
        $this->log($request, "Nowy token API dla {$site->domain}.", site: $site);

        return response()->json(['api_token' => $token, 'env' => "WECMS_HUB_TOKEN={$token}"]);
    }

    private function siteData(Request $request, ?Site $site = null): array
    {
        $req = $site ? 'sometimes' : 'required';
        $data = $request->validate([
            'customer_id' => [$req, 'exists:customers,id'],
            'name' => [$req, 'string', 'max:255'],
            'domain' => [$req, 'string', 'max:255'],
            'hosting' => [$site ? 'sometimes' : 'nullable', Rule::in(array_keys(Site::HOSTING))],
            'server' => ['nullable', 'string', 'max:50'],
            'path' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (isset($data['domain'])) {
            $data['domain'] = LicenseIssuer::normalizeDomain($data['domain']);
            abort_if(Site::where('domain', $data['domain'])->when($site, fn ($q) => $q->whereKeyNot($site->id))->exists(), 422, 'Ta domena jest już w rejestrze.');
        }
        if (! $site) {
            $data['hosting'] ??= 'own';
        }

        return $data;
    }

    // ── Cennik ──────────────────────────────────────────────────────────────

    public function products(): JsonResponse
    {
        return response()->json(Product::orderBy('sort')->get());
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $p = Product::create($this->productData($request));
        $this->log($request, "Dodano do cennika: {$p->name}.");

        return response()->json($p, 201);
    }

    public function updateProduct(Request $request, string $id): JsonResponse
    {
        $p = Product::where('id', $id)->orWhere('code', $id)->firstOrFail();
        $p->update($this->productData($request, $p));
        $this->log($request, "Zmieniono w cenniku: {$p->name} ({$p->priceLabel()}).");

        return response()->json($p);
    }

    private function productData(Request $request, ?Product $p = null): array
    {
        $req = $p ? 'sometimes' : 'required';
        $data = $request->validate([
            'code' => [$req, 'alpha_dash', 'max:50', Rule::unique('products')->ignore($p?->id)],
            'name' => [$req, 'string', 'max:255'],
            'type' => [$req, Rule::in(array_keys(Product::TYPES))],
            'feature' => ['nullable', 'string', 'max:50'],
            'plan' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'regex:/^\d[\d\s]*([.,]\d{1,2})?$/'],
            'price_net' => ['nullable', 'integer', 'min:0'],
            'vat_rate' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'period' => [$req, Rule::in(array_keys(Product::PERIODS))],
            'orderable' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ]);
        if ($request->has('price')) {
            $data['price_net'] = Money::parse($data['price'] ?? null);
        }
        unset($data['price']);

        return $data;
    }

    // ── Usługi witryn ───────────────────────────────────────────────────────

    public function subscriptions(Request $request): JsonResponse
    {
        $subs = Subscription::with(['site:id,name,domain', 'product:id,code,name,type,feature,plan,period'])
            ->when($request->query('site_id'), fn ($b, $s) => $b->where('site_id', $s))
            ->when($request->query('expiring_days'), fn ($b, $d) => $b->expiringWithin((int) $d))
            ->orderBy('expires_on')->get();
        if ($status = $request->query('status')) {
            $subs = $subs->filter(fn ($s) => $s->status() === $status)->values();
        }

        return response()->json($subs->map(fn (Subscription $s) => $s->makeVisible('module_key')->toArray() + ['status' => $s->status()]));
    }

    public function storeSubscription(Request $request): JsonResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'exists:sites,id'],
            'product' => ['required', 'string'],
            'starts_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'price' => ['nullable', 'regex:/^\d[\d\s]*([.,]\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $product = Product::where('id', $data['product'])->orWhere('code', $data['product'])->firstOrFail();
        $starts = Carbon::parse($data['starts_on'] ?? today());
        $sub = Subscription::create([
            'site_id' => $data['site_id'],
            'product_id' => $product->id,
            'starts_on' => $starts,
            'expires_on' => $data['expires_on'] ?? ($product->isRecurring() ? $starts->copy()->addMonthsNoOverflow($product->periodMonths()) : null),
            'price_net' => Money::parse($data['price'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);
        $this->orders->syncEditionLicense($sub->fresh(['product', 'site.customer', 'license']));
        $this->log($request, "Dodano usługę „{$product->name}” dla {$sub->site->domain}.", site: $sub->site);

        return response()->json($sub->fresh()->makeVisible('module_key'), 201);
    }

    public function updateSubscription(Request $request, int $id): JsonResponse
    {
        $sub = Subscription::findOrFail($id);
        $data = $request->validate([
            'starts_on' => ['sometimes', 'date'],
            'expires_on' => ['nullable', 'date'],
            'price' => ['nullable', 'regex:/^\d[\d\s]*([.,]\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:255'],
            'reactivate' => ['sometimes', 'boolean'],
        ]);
        if ($request->has('price')) {
            $data['price_net'] = Money::parse($data['price'] ?? null);
        }
        if ($request->boolean('reactivate')) {
            $sub->cancelled_at = null;
        }
        unset($data['price'], $data['reactivate']);
        $sub->fill($data)->save();
        $this->orders->syncEditionLicense($sub->fresh(['product', 'site.customer', 'license']));
        $this->log($request, "Zmieniono usługę #{$sub->id} ({$sub->site->domain}).", site: $sub->site);

        return response()->json($sub->fresh()->makeVisible('module_key'));
    }

    public function cancelSubscription(Request $request, int $id): JsonResponse
    {
        $sub = Subscription::with('license', 'site', 'product')->findOrFail($id);
        $sub->forceFill(['cancelled_at' => now()])->save();
        if ($sub->license?->isCurrent()) {
            $this->issuer->revoke($sub->license, 'Zakończona usługa #'.$sub->id);
        }
        $this->log($request, "Zakończono usługę „{$sub->product->name}” ({$sub->site->domain}).", site: $sub->site);

        return response()->json($sub->fresh());
    }

    // ── Płatności ───────────────────────────────────────────────────────────

    public function ordersIndex(Request $request): JsonResponse
    {
        return response()->json(Order::with(['customer:id,name', 'site:id,domain', 'items'])
            ->when($request->query('status'), fn ($b, $s) => $b->where('status', $s))
            ->when($request->query('site_id'), fn ($b, $s) => $b->where('site_id', $s))
            ->latest('id')->limit(min(500, $request->integer('limit', 100)))->get()
            ->map(fn (Order $o) => $o->toArray() + ['pay_url' => $o->payUrl(), 'overdue' => $o->isOverdue()]));
    }

    public function order(int $id): JsonResponse
    {
        $o = Order::with(['customer', 'site', 'items'])->findOrFail($id);

        return response()->json($o->toArray() + ['pay_url' => $o->payUrl(), 'overdue' => $o->isOverdue()]);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'exists:sites,id'],
            'subscriptions' => ['array'], 'subscriptions.*' => ['integer'],
            'products' => ['array'], 'products.*' => ['string'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $site = Site::findOrFail($data['site_id']);
        $codes = $data['products'] ?? [];
        $lines = [
            ...$site->subscriptions()->with('product')->whereIn('id', $data['subscriptions'] ?? [])->get()->all(),
            ...Product::whereIn('code', $codes)->orWhereIn('id', array_filter($codes, 'is_numeric'))->get()->all(),
        ];

        try {
            $order = $this->orders->create($site, $lines, 'panel', $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()->json($order->load('items')->toArray() + ['pay_url' => $order->payUrl()], 201);
    }

    public function updateOrder(Request $request, int $id): JsonResponse
    {
        $o = Order::findOrFail($id);
        $o->forceFill($request->validate([
            'invoice_number' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_on' => ['sometimes', 'date'],
        ]))->save();

        return response()->json($o);
    }

    public function payOrder(Request $request, int $id): JsonResponse
    {
        $o = Order::findOrFail($id);
        $data = $request->validate([
            'method' => ['sometimes', Rule::in(array_keys(Order::METHODS))],
            'invoice_number' => ['nullable', 'string', 'max:50'],
            'paid_on' => ['nullable', 'date'],
        ]);
        try {
            $this->orders->markPaid($o, $data['method'] ?? 'transfer', $data['invoice_number'] ?? null, isset($data['paid_on']) ? Carbon::parse($data['paid_on'])->setTimeFrom(now()) : null);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()->json($o->fresh('items'));
    }

    public function cancelOrder(int $id): JsonResponse
    {
        $o = Order::findOrFail($id);
        try {
            $this->orders->cancel($o);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()->json($o->fresh());
    }

    // ── Klucze SektorCMS ────────────────────────────────────────────────────────

    public function licenses(Request $request): JsonResponse
    {
        return response()->json(License::with('customer:id,name')
            ->when($request->query('status'), fn ($b, $s) => $b->inStatus($s))
            ->when($request->query('domain'), fn ($b, $d) => $b->where('domain', 'like', "%{$d}%"))
            ->latest('id')->get()->map(fn (License $l) => $l->toArray() + ['status' => $l->status()]));
    }

    public function license(int $id): JsonResponse
    {
        $l = License::with('customer')->findOrFail($id)->makeVisible('license_key');

        return response()->json($l->toArray() + ['status' => $l->status()]);
    }

    public function storeLicense(Request $request): JsonResponse
    {
        $data = $this->licenseData($request, withCustomer: true);
        $l = $this->issuer->issue(Customer::findOrFail($data['customer_id']), $data);

        return response()->json($l->makeVisible('license_key'), 201);
    }

    public function renewLicense(Request $request, int $id): JsonResponse
    {
        $old = License::findOrFail($id);
        abort_unless($old->isCurrent(), 422, 'Ten klucz jest już zastąpiony albo unieważniony.');
        $new = $this->issuer->renew($old, $this->licenseData($request, withCustomer: false));

        return response()->json($new->makeVisible('license_key'), 201);
    }

    public function revokeLicense(Request $request, int $id): JsonResponse
    {
        $l = License::findOrFail($id);
        $this->issuer->revoke($l, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']);

        return response()->json($l->fresh());
    }

    private function licenseData(Request $request, bool $withCustomer): array
    {
        return $request->validate([
            'customer_id' => $withCustomer ? ['required', 'integer', 'exists:customers,id'] : ['exclude'],
            'domain' => ['required', 'string', 'max:255'],
            'edition' => ['required', Rule::in(array_keys(config('licensing.editions')))],
            'expires_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]) + ['expires_on' => null, 'note' => null];
    }

    private function log(Request $request, string $description, ?Customer $customer = null, ?Site $site = null): void
    {
        $name = $request->attributes->get('admin_token')?->name ?? 'API';
        Activity::log("[API: {$name}] {$description}", customer: $customer, site: $site);
    }
}
