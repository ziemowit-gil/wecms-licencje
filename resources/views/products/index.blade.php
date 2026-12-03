@extends('layout')
@section('title', 'Cennik')
@section('content')
    <div class="page-head">
        <h1>Cennik</h1>
        <a class="btn" href="{{ route('products.create') }}">Dodaj pozycję</a>
    </div>
    <p class="muted">Pozycje z ceną i zaznaczonym „można zamówić z CMS” widzi administrator witryny w zakładce Licencje i płatności.</p>
    <div class="table-wrap">
        <table>
            <caption class="sr-only">Cennik: ceny netto, stawka VAT i brutto</caption>
            <thead><tr><th scope="col">Pozycja</th><th scope="col">Rodzaj</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">VAT</th><th scope="col" class="num-cell">Brutto</th><th scope="col">Zamawianie z CMS</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
            <tbody>
                @foreach ($products as $product)
                    <tr>
                        <td>{{ $product->name }} @unless ($product->active)<span class="muted">(wyłączona)</span>@endunless<br><span class="muted"><code>{{ $product->code }}</code></span></td>
                        <td>{{ $product->typeLabel() }}@if ($product->feature) <span class="muted">({{ $product->feature }}{{ $product->plan ? ', '.$product->plan : '' }})</span>@endif</td>
                        @if ($product->price_net === null)
                            <td colspan="3">cena do ustalenia</td>
                        @else
                            <td class="num-cell">{{ \App\Hub\Money::format($product->price_net) }}@if ($product->period !== 'once')<br><span class="muted">/ {{ $product->periodLabel() }}</span>@endif</td>
                            <td class="num-cell">{{ \App\Hub\Invoicing::rateLabel($product->vat_rate) }}</td>
                            <td class="num-cell"><strong>{{ \App\Hub\Money::format($product->priceGross()) }}</strong>@if ($product->period !== 'once')<br><span class="muted">/ {{ $product->periodLabel() }}</span>@endif</td>
                        @endif
                        <td>{{ $product->orderable ? 'tak' : 'nie' }}</td>
                        <td><a href="{{ route('products.edit', $product) }}">Edytuj<span class="sr-only"> {{ $product->name }}</span></a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
