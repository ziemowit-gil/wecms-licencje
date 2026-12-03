<?php

namespace App\Http\Controllers;

use App\Hub\Money;
use App\Hub\OrderService;
use App\Models\Activity;
use App\Models\Product;
use App\Models\Site;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Usługi witryny dodawane ręcznie (np. licencja przyznana w umowie, bez płatności przez usługę). */
class SubscriptionController extends Controller
{
    public function store(Request $request, Site $site, OrderService $orders)
    {
        $data = $this->validated($request);
        $sub = $site->subscriptions()->create($data);
        $orders->syncEditionLicense($sub->fresh(['product', 'site.customer', 'license']));
        Activity::log("Dodano usługę „{$sub->product->name}” dla {$site->domain}.", site: $site);

        return redirect()->route('sites.show', $site)->with('status', 'Usługa dodana.');
    }

    public function edit(Subscription $subscription)
    {
        return view('subscriptions.form', ['sub' => $subscription->load('site', 'product')]);
    }

    public function update(Request $request, Subscription $subscription, OrderService $orders)
    {
        $data = $this->validated($request, $subscription);
        $subscription->update($data);
        $orders->syncEditionLicense($subscription->fresh(['product', 'site.customer', 'license']));
        Activity::log("Zmieniono usługę „{$subscription->product->name}” ({$subscription->site->domain}).", site: $subscription->site);

        return redirect()->route('sites.show', $subscription->site)->with('status', 'Zapisano usługę.');
    }

    public function cancel(Subscription $subscription)
    {
        $subscription->forceFill(['cancelled_at' => now()])->save();
        if ($subscription->license?->isCurrent()) {
            app(\App\Licensing\LicenseIssuer::class)->revoke($subscription->license, 'Zakończona usługa #'.$subscription->id);
        }
        Activity::log("Zakończono usługę „{$subscription->product->name}” ({$subscription->site->domain}).", site: $subscription->site);

        return redirect()->route('sites.show', $subscription->site)->with('status', 'Usługa zakończona.');
    }

    private function validated(Request $request, ?Subscription $sub = null): array
    {
        $data = $request->validate([
            'product_id' => [$sub ? 'nullable' : 'required', 'exists:products,id'],
            'starts_on' => ['required', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'price' => ['nullable', 'regex:/^\d[\d\s]*([.,]\d{1,2})?$/'],
            'price_kind' => ['nullable', Rule::in(['net', 'gross'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['price.regex' => 'Podaj kwotę, np. 1200 albo 1200,50.']);

        $product = $sub ? $sub->product : Product::find($data['product_id']);
        $price = Money::parse($data['price'] ?? null);
        // Cenę indywidualną można wpisać netto albo brutto; w bazie zawsze netto (VAT ze stawki produktu).
        $data['price_net'] = $price !== null && ($data['price_kind'] ?? 'net') === 'gross'
            ? Product::netFromGross($price, (int) $product->vat_rate)
            : $price;
        unset($data['price'], $data['price_kind']);

        if ($sub) {
            unset($data['product_id']);
        } elseif (Product::find($data['product_id'])?->isRecurring() && empty($data['expires_on'])) {
            $data['expires_on'] = \Carbon\Carbon::parse($data['starts_on'])->addMonthsNoOverflow(Product::find($data['product_id'])->periodMonths())->toDateString();
        }
        return $data;
    }
}
