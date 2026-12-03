<?php

namespace App\Http\Controllers;

use App\Hub\Money;
use App\Models\Activity;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index()
    {
        return view('products.index', ['products' => Product::orderBy('sort')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('products.form', ['product' => new Product(['vat_rate' => 23, 'period' => 'year', 'active' => true, 'orderable' => true])]);
    }

    public function store(Request $request)
    {
        $product = Product::create($this->validated($request));
        Activity::log("Dodano do cennika: {$product->name}.");

        return redirect()->route('products.index')->with('status', 'Pozycja dodana do cennika.');
    }

    public function edit(Product $product)
    {
        return view('products.form', ['product' => $product]);
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));
        Activity::log("Zmieniono w cenniku: {$product->name} ({$product->priceLabel()}).");

        return redirect()->route('products.index')->with('status', 'Zapisano cennik.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:50', Rule::unique('products')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'feature' => ['nullable', 'string', 'max:50'],
            'plan' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'regex:/^\d[\d\s]*([.,]\d{1,2})?$/'],
            'price_kind' => ['nullable', Rule::in(['net', 'gross'])],
            'vat_rate' => ['required', 'integer', 'min:0', 'max:99'],
            'period' => ['required', Rule::in(array_keys(Product::PERIODS))],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], ['price.regex' => 'Podaj kwotę, np. 1200 albo 1200,50.']);

        // Cenę można wpisać netto albo brutto; w bazie zawsze netto (brutto liczy się ze stawki VAT).
        $price = Money::parse($data['price'] ?? null);
        $data['price_net'] = $price !== null && ($data['price_kind'] ?? 'net') === 'gross'
            ? Product::netFromGross($price, (int) $data['vat_rate'])
            : $price;
        unset($data['price'], $data['price_kind']);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['active'] = $request->boolean('active');
        $data['orderable'] = $request->boolean('orderable');

        return $data;
    }
}
