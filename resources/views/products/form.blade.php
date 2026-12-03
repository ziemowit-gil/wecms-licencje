@extends('layout')
@section('title', $product->exists ? 'Edytuj pozycję cennika' : 'Dodaj do cennika')
@section('content')
    <h1>{{ $product->exists ? $product->name : 'Dodaj do cennika' }}</h1>
    <form method="post" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" class="card" novalidate>
        @csrf
        @if ($product->exists) @method('put') @endif
        @include('partials.field', ['name' => 'name', 'label' => 'Nazwa', 'required' => true, 'value' => $product->name])
        @include('partials.field', ['name' => 'code', 'label' => 'Kod', 'required' => true, 'value' => $product->code, 'hint' => 'Litery, cyfry, myślniki. CMS zamawia po kodzie.'])
        @include('partials.field', ['name' => 'type', 'label' => 'Rodzaj', 'type' => 'select', 'required' => true, 'options' => \App\Models\Product::TYPES, 'value' => $product->type])
        @include('partials.field', ['name' => 'feature', 'label' => 'Funkcja w CMS', 'value' => $product->feature,
            'hint' => 'Wersja płatna: edycja klucza (standard, premium, municipality). Licencja modułu: identyfikator modułu (np. donations).'])
        @include('partials.field', ['name' => 'plan', 'label' => 'Plan modułu', 'value' => $product->plan, 'hint' => 'Np. basic albo pro.'])
        @include('partials.field', ['name' => 'description', 'label' => 'Opis', 'type' => 'textarea', 'rows' => 3, 'value' => $product->description])
        <fieldset class="field">
            <legend>Cenę wpisuję jako</legend>
            <ul class="checks" style="display:flex;gap:1.5rem;margin:0">
                <li><input type="radio" id="price_kind_net" name="price_kind" value="net" @checked(old('price_kind', 'net') === 'net')><label for="price_kind_net">netto</label></li>
                <li><input type="radio" id="price_kind_gross" name="price_kind" value="gross" @checked(old('price_kind') === 'gross')><label for="price_kind_gross">brutto</label></li>
            </ul>
        </fieldset>
        @include('partials.field', ['name' => 'price', 'label' => 'Cena (zł)', 'value' => $product->price_net !== null ? number_format($product->price_net / 100, 2, ',', '') : '', 'hint' => 'Puste = cena do ustalenia (nie da się zamówić). Wpisana brutto zapisze się jako netto wyliczone ze stawki VAT.'])
        @include('partials.field', ['name' => 'vat_rate', 'label' => 'Stawka VAT (%)', 'required' => true, 'value' => $product->vat_rate])
        <p id="price-both" class="muted" role="status" aria-live="polite" style="margin-top:-.5rem">
            @if ($product->price_net !== null)Netto {{ \App\Hub\Money::format($product->price_net) }}, brutto {{ \App\Hub\Money::format($product->priceGross()) }}.@endif
        </p>
        @include('partials.field', ['name' => 'period', 'label' => 'Okres', 'type' => 'select', 'required' => true, 'options' => \App\Models\Product::PERIODS, 'value' => $product->period])
        @include('partials.field', ['name' => 'sort', 'label' => 'Kolejność', 'value' => $product->sort])
        <ul class="checks">
            <li><input type="checkbox" id="active" name="active" value="1" @checked(old('active', $product->active))><label for="active">Aktywna</label></li>
            <li><input type="checkbox" id="orderable" name="orderable" value="1" @checked(old('orderable', $product->orderable))><label for="orderable">Można zamówić z CMS</label></li>
        </ul>
        <div class="actions">
            <button type="submit" class="btn">Zapisz</button>
            <a href="{{ route('products.index') }}">Anuluj</a>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var price = document.getElementById('f-price'), vat = document.getElementById('f-vat_rate'), out = document.getElementById('price-both');
    var fmt = function (g) { return (g / 100).toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '\u00a0zł'; };
    function update() {
        var v = (price.value || '').replace(/[\s\u00a0zł]/g, '').replace(',', '.'), rate = parseInt(vat.value, 10);
        if (v === '' || isNaN(parseFloat(v)) || isNaN(rate)) { out.textContent = ''; return; }
        var amount = Math.round(parseFloat(v) * 100), gross = document.getElementById('price_kind_gross').checked;
        var net = gross ? Math.round(amount * 100 / (100 + rate)) : amount;
        out.textContent = 'Netto ' + fmt(net) + ', brutto ' + fmt(gross ? amount : Math.round(net * (100 + rate) / 100)) + '.';
    }
    [price, vat].forEach(function (el) { el.addEventListener('input', update); });
    document.querySelectorAll('input[name=price_kind]').forEach(function (el) {
        el.addEventListener('change', function () {
            // Przełączenie przelicza wpisaną kwotę na drugą postać, żeby cena się nie zmieniła.
            var v = (price.value || '').replace(/[\s\u00a0zł]/g, '').replace(',', '.'), rate = parseInt(vat.value, 10);
            if (v !== '' && !isNaN(parseFloat(v)) && !isNaN(rate)) {
                var a = parseFloat(v) * 100;
                var r = el.value === 'gross' ? Math.round(a * (100 + rate) / 100) : Math.round(a * 100 / (100 + rate));
                price.value = (r / 100).toFixed(2).replace('.', ',');
            }
            update();
        });
    });
})();
</script>
@endpush
