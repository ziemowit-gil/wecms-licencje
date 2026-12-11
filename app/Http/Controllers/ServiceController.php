<?php

namespace App\Http\Controllers;

use App\Hub\ServiceHealth;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Usługi dodatkowe klientów poza SektorCMS (Nextcloud, poczta, hosting, inne). */
class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $kind = (string) $request->query('rodzaj', '');
        $search = trim((string) $request->query('q', ''));

        return view('services.index', [
            'services' => Service::with('customer')->withCount(['subscriptions' => fn ($q) => $q->whereNull('cancelled_at')])
                ->when(array_key_exists($kind, Service::KINDS), fn ($q) => $q->where('kind', $kind))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"))))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'kind' => $kind,
            'search' => $search,
        ]);
    }

    public function create(Request $request)
    {
        return view('services.form', [
            'service' => new Service(['customer_id' => $request->integer('customer') ?: null, 'kind' => $request->query('rodzaj', 'nextcloud'), 'monitor' => true]),
            'customers' => Customer::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $service = Service::create($this->validated($request));
        Activity::create(['user_id' => auth()->id(), 'customer_id' => $service->customer_id, 'description' => "Dodano usługę dodatkową {$service->label()} ({$service->kindLabel()})."]);
        if ($service->monitor && $service->url) {
            ServiceHealth::check($service);
        }

        return redirect()->route('services.show', $service)->with('status', 'Usługa dodana.');
    }

    public function show(Service $service)
    {
        $service->load(['customer', 'subscriptions' => fn ($q) => $q->with('product')->orderBy('cancelled_at')->orderBy('expires_on')]);

        return view('services.show', [
            'service' => $service,
            'orders' => Order::where('service_id', $service->id)->with('customer', 'service')->latest('id')->limit(20)->get(),
            'tickets' => $service->tickets()->with('customer', 'site', 'service', 'subscription.product')->limit(10)->get(),
            'products' => Product::where('active', true)->orderBy('sort')->get(),
        ]);
    }

    public function edit(Service $service)
    {
        return view('services.form', ['service' => $service, 'customers' => Customer::orderBy('name')->pluck('name', 'id')]);
    }

    public function update(Request $request, Service $service)
    {
        $service->update($this->validated($request));
        Activity::create(['user_id' => auth()->id(), 'customer_id' => $service->customer_id, 'description' => "Zmieniono usługę dodatkową {$service->label()}."]);

        return redirect()->route('services.show', $service)->with('status', 'Zapisano zmiany.');
    }

    public function destroy(Service $service)
    {
        if ($service->subscriptions()->exists() || $service->orders()->exists()) {
            return back()->with('error', 'Usługi z opłatami albo płatnościami nie można usunąć. Zakończ opłaty i wyłącz sprawdzanie.');
        }
        $customer = $service->customer;
        Activity::create(['user_id' => auth()->id(), 'customer_id' => $service->customer_id, 'description' => "Usunięto usługę dodatkową {$service->label()}."]);
        $service->delete();

        return redirect()->route('customers.show', $customer)->with('status', 'Usługa usunięta.');
    }

    public function check(Service $service)
    {
        $h = ServiceHealth::check($service);

        return back()->with($h['error'] ? 'error' : 'status', $h['error'] ? 'Sprawdzenie: '.$h['error'] : 'Sprawdzono: HTTP '.($h['http'] ?? '—')
            .(! empty($h['nextcloud']['version']) ? ', Nextcloud '.$h['nextcloud']['version'] : '').'.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'kind' => ['required', Rule::in(array_keys(Service::KINDS))],
            'name' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'server' => ['nullable', 'string', 'max:50'],
            'path' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['url.url' => 'Podaj pełny adres z https://, np. https://nc.example.org.'], [
            'customer_id' => 'klient', 'kind' => 'rodzaj', 'name' => 'nazwa', 'url' => 'adres',
        ]);
        $data['monitor'] = $request->boolean('monitor');

        return $data;
    }
}
