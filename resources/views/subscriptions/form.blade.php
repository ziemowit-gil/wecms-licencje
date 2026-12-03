@extends('layout')
@section('title', 'Zmień usługę')
@section('content')
    <h1>{{ $sub->product->name }} — {{ $sub->site->domain }}</h1>
    <form method="post" action="{{ route('subscriptions.update', $sub) }}" class="card" novalidate>
        @csrf @method('put')
        @include('partials.field', ['name' => 'starts_on', 'label' => 'Od', 'type' => 'date', 'required' => true, 'value' => $sub->starts_on->toDateString()])
        @include('partials.field', ['name' => 'expires_on', 'label' => 'Do', 'type' => 'date', 'value' => $sub->expires_on?->toDateString(), 'hint' => 'Puste = bezterminowo.'])
        @include('partials.price-input', ['label' => 'Cena indywidualna (zł)', 'vat' => $sub->product->vat_rate, 'value' => $sub->price_net !== null ? number_format($sub->price_net / 100, 2, ',', '') : '', 'hint' => 'Puste = cena z cennika ('.($sub->product->price_net === null ? 'do ustalenia' : \App\Hub\Money::format($sub->product->price_net).' netto / '.\App\Hub\Money::format($sub->product->priceGross()).' brutto').').'])
        @include('partials.field', ['name' => 'notes', 'label' => 'Notatka', 'value' => $sub->notes])
        @if ($sub->module_key)
            <p><strong>Klucz licencji modułu</strong> (CMS pobiera go sam po połączeniu):</p>
            <p class="key-box">{{ $sub->module_key }}</p>
        @endif
        <div class="actions">
            <button type="submit" class="btn">Zapisz</button>
            <a href="{{ route('sites.show', $sub->site) }}">Anuluj</a>
        </div>
    </form>
@endsection
