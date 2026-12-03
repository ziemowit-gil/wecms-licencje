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
        @include('partials.field', ['name' => 'price', 'label' => 'Cena netto (zł)', 'value' => $product->price_net !== null ? number_format($product->price_net / 100, 2, ',', '') : '', 'hint' => 'Puste = cena do ustalenia (nie da się zamówić).'])
        @include('partials.field', ['name' => 'vat_rate', 'label' => 'Stawka VAT (%)', 'required' => true, 'value' => $product->vat_rate])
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
