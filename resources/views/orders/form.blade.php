@extends('layout')
@section('title', 'Nowa płatność')
@section('content')
    @php($isService = $site instanceof \App\Models\Service)
    <h1>Nowa płatność — {{ $isService ? $site->label() : $site->domain }}</h1>
    <form method="post" action="{{ route('orders.store') }}" class="card" novalidate>
        @csrf
        <input type="hidden" name="{{ $isService ? 'service_id' : 'site_id' }}" value="{{ $site->id }}">
        @if ($renewable->isNotEmpty())
            <fieldset>
                <legend>{{ $isService ? 'Odnowienie opłat usługi' : 'Odnowienie usług witryny' }}</legend>
                <ul class="checks">
                    @foreach ($renewable as $sub)
                        <li><input type="checkbox" id="s{{ $sub->id }}" name="subscriptions[]" value="{{ $sub->id }}" @checked(in_array($sub->id, old('subscriptions', [])))>
                            <label for="s{{ $sub->id }}">{{ $sub->product->name }} — do {{ $sub->expires_on?->format('d.m.Y') ?? 'bezterminowo' }}, {{ $sub->priceLabel() }} / {{ $sub->product->periodLabel() }}</label></li>
                    @endforeach
                </ul>
            </fieldset>
        @endif
        <fieldset>
            <legend>Nowe usługi</legend>
            <ul class="checks">
                @foreach ($products as $product)
                    <li><input type="checkbox" id="p{{ $product->id }}" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, old('products', []))) @disabled($product->price_net === null)>
                        <label for="p{{ $product->id }}">{{ $product->name }} — {{ $product->priceLabel() }}</label></li>
                @endforeach
            </ul>
            <p class="hint">Pozycje bez ceny są wyłączone — uzupełnij <a href="{{ route('products.index') }}">cennik</a>.</p>
        </fieldset>
        @include('partials.field', ['name' => 'notes', 'label' => 'Uwagi', 'type' => 'textarea', 'rows' => 2])
        <div class="actions">
            <button type="submit" class="btn">Utwórz płatność</button>
            <a href="{{ $isService ? route('services.show', $site) : route('sites.show', $site) }}">Anuluj</a>
        </div>
    </form>
@endsection
