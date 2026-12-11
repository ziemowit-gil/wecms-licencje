<?php

namespace App\Http\Controllers;

use App\Hub\CustomerFilter;
use App\Hub\Helpdesk;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\MailTemplate;
use App\Models\Product;
use App\Models\Site;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $filter = new CustomerFilter($request->query());

        return view('customers.index', [
            'filter' => $filter,
            'customers' => $filter->customers()
                ->withCount(['licenses', 'sites', 'orders as pending_orders_count' => fn ($q) => $q->where('status', 'pending')])
                ->orderBy('name')
                ->paginate(50)
                ->withQueryString(),
            'servers' => Site::whereNotNull('server')->where('server', '!=', '')->distinct()->orderBy('server')->pluck('server'),
            'products' => Product::orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'templates' => MailTemplate::orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('customers.form', ['customer' => new Customer]);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($this->validated($request));
        Activity::log("Dodano klienta {$customer->name}.", customer: $customer);

        return redirect()->route('customers.show', $customer)->with('status', 'Klient dodany.');
    }

    public function show(Customer $customer)
    {
        return view('customers.show', [
            'customer' => $customer->load('licenses', 'sites', 'services', 'orders.site', 'orders.customer'),
            'mails' => $customer->mails()->with('campaign.user', 'site')->limit(50)->get(),
            'tickets' => $customer->tickets()->with('site', 'service', 'subscription.product')->limit(20)->get(),
        ]);
    }

    /** Odświeża dane z helpdesku dla wszystkich klientów. */
    public function helpdeskSync()
    {
        try {
            $r = Helpdesk::sync();
        } catch (\Throwable $e) {
            return back()->with('error', 'Helpdesk: '.$e->getMessage());
        }

        return back()->with('status', "Helpdesk: powiązano {$r['matched']} z {$r['customers']} klientów.");
    }

    public function edit(Customer $customer)
    {
        return view('customers.form', ['customer' => $customer]);
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request));
        Activity::log("Zmieniono dane klienta {$customer->name}.", customer: $customer);

        return redirect()->route('customers.show', $customer)->with('status', 'Zapisano zmiany.');
    }

    public function destroy(Customer $customer)
    {
        if ($customer->licenses()->exists() || $customer->sites()->exists()) {
            return back()->with('error', 'Nie można usunąć klienta, który ma licencje albo witryny.');
        }

        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Klient usunięty.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'nip' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'helpdesk_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
