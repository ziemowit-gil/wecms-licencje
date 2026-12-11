@extends('layout')
@section('title', 'Klienci')
@section('content')
    @php
        $sel = fn ($key, $options, $label, $placeholder = 'Wszystkie') => compact('key', 'options', 'label', 'placeholder');
        $selects = [
            $sel('hosting', \App\Models\Site::HOSTING, 'Hosting'),
            $sel('server', $servers->combine($servers)->all(), 'Serwer'),
            $sel('edition', \App\Hub\CustomerFilter::EDITIONS, 'Edycja CMS'),
            $sel('product', $products->pluck('name', 'id')->all(), 'Aktywna usługa', 'Dowolna'),
            $sel('payments', \App\Hub\CustomerFilter::PAYMENTS, 'Płatności', 'Dowolne'),
            $sel('demo', \App\Hub\CustomerFilter::DEMO, 'Wersja demo', 'Dowolna'),
            $sel('email', \App\Hub\CustomerFilter::EMAIL, 'E-mail', 'Dowolny'),
            $sel('extra', ['any' => 'Dowolna'] + \App\Models\Service::KINDS, 'Usługa dodatkowa', 'Bez znaczenia'),
        ];
    @endphp
    <div class="page-head">
        <h1>Klienci <span class="count">{{ $customers->total() }}</span></h1>
        <div class="actions">
            <a href="{{ route('campaigns.index') }}">Korespondencja</a>
            <a class="btn" href="{{ route('customers.create') }}">Dodaj klienta</a>
        </div>
    </div>

    @include('partials.env-switch')

    <form method="get" class="filter-bar" role="search" aria-label="Filtruj klientów">
        @if ($filter->get('env') !== '')<input type="hidden" name="env" value="{{ $filter->get('env') }}">@endif
        <div class="field field-wide">
            <label for="q">Szukaj</label>
            <input id="q" type="search" name="q" value="{{ $filter->get('q') }}" placeholder="nazwa, e-mail, NIP, osoba">
        </div>
        @foreach ($selects as $s)
            <div class="field">
                <label for="f-{{ $s['key'] }}">{{ $s['label'] }}</label>
                <select id="f-{{ $s['key'] }}" name="{{ $s['key'] }}">
                    <option value="">{{ $s['placeholder'] }}</option>
                    @foreach ($s['options'] as $v => $l)
                        <option value="{{ $v }}" @selected($filter->get($s['key']) === (string) $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="field">
            <label for="f-expiring">Wygasa w ciągu (dni)</label>
            <input id="f-expiring" type="number" name="expiring" min="1" max="3650" inputmode="numeric" value="{{ $filter->get('expiring') }}">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn secondary">Filtruj</button>
            @if (array_diff(array_keys($filter->values), ['env']))<a href="{{ route('customers.index', array_filter(['env' => $filter->get('env')])) }}">Wyczyść</a>@endif
        </div>
    </form>

    @if ($customers->isEmpty())
        <p class="muted">Brak klientów{{ $filter->active() ? ' dla tego filtra' : '' }}.</p>
    @else
        <form method="get" action="{{ route('campaigns.create') }}" id="mass-mail" class="bulk-bar" aria-label="Mail do klientów">
            @foreach ($filter->values as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <span id="selected-count" class="bulk-count" aria-live="polite">Zaznaczono: 0</span>
            <label for="mm-template" class="sr-only">Szablon maila</label>
            <select id="mm-template" name="template" required>
                @foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                <option value="free">Dowolna treść (napiszę sam)</option>
            </select>
            <label for="mm-per-site" class="sr-only">Klient z kilkoma witrynami</label>
            <select id="mm-per-site" name="per_site">
                <option value="each">mail na każdą witrynę</option>
                <option value="first">jeden mail na klienta</option>
            </select>
            <button type="submit" class="btn" name="scope" value="selected">Wyślij do zaznaczonych</button>
            <button type="submit" class="btn secondary" name="scope" value="filter">Wyślij do wszystkich z filtra ({{ $customers->total() }})</button>
        </form>

        <div class="table-wrap">
            <table>
                <caption class="sr-only">Klienci — {{ $customers->total() }} pozycji</caption>
                <thead><tr>
                    <th scope="col" class="check-cell"><input type="checkbox" id="check-all" aria-label="Zaznacz wszystkich na tej stronie"></th>
                    <th scope="col">Nazwa</th><th scope="col">E-mail</th>
                    <th scope="col" class="num-cell">Witryny</th><th scope="col" class="num-cell">Do zapłaty</th><th scope="col" class="num-cell">Licencje</th>
                </tr></thead>
                <tbody>
                    @foreach ($customers as $customer)
                        <tr>
                            <td class="check-cell"><input type="checkbox" name="ids[]" value="{{ $customer->id }}" form="mass-mail" aria-label="Zaznacz: {{ $customer->name }}"></td>
                            <td><a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a></td>
                            <td>{{ $customer->email ?: '—' }}</td>
                            <td class="num-cell">{{ $customer->sites_count }}</td>
                            <td class="num-cell">@if ($customer->pending_orders_count)<span class="status status-pending">{{ $customer->pending_orders_count }}</span>@else 0 @endif</td>
                            <td class="num-cell">{{ $customer->licenses_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $customers->links() }}</div>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    var all = document.getElementById('check-all'), out = document.getElementById('selected-count'); if (!all) return;
    var boxes = function () { return document.querySelectorAll('input[name="ids[]"]'); };
    function count() { var n = 0; boxes().forEach(function (c) { if (c.checked) n++; }); out.textContent = 'Zaznaczono: ' + n; }
    all.addEventListener('change', function () { boxes().forEach(function (c) { c.checked = all.checked; }); count(); });
    boxes().forEach(function (c) { c.addEventListener('change', count); });
})();
</script>
@endpush
