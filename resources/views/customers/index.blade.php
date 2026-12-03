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
            $sel('email', \App\Hub\CustomerFilter::EMAIL, 'Adres e-mail', 'Dowolny'),
        ];
    @endphp
    <div class="page-head">
        <h1>Klienci</h1>
        <div class="actions">
            <a class="btn secondary" href="{{ route('campaigns.index') }}">Historia korespondencji</a>
            <a class="btn" href="{{ route('customers.create') }}">Dodaj klienta</a>
        </div>
    </div>

    <form method="get" class="filters" role="search" aria-label="Filtruj klientów">
        <div class="field">
            <label for="q">Szukaj</label>
            <input id="q" type="search" name="q" value="{{ $filter->get('q') }}" aria-describedby="q-hint">
            <span id="q-hint" class="hint">Nazwa, e-mail, NIP lub osoba</span>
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
            <label for="f-expiring">Usługa wygasa w ciągu</label>
            <input id="f-expiring" type="number" name="expiring" min="1" max="3650" inputmode="numeric" value="{{ $filter->get('expiring') }}" aria-describedby="f-expiring-hint">
            <span id="f-expiring-hint" class="hint">dni, np. 30</span>
        </div>
        <button type="submit" class="btn secondary">Filtruj</button>
        @if ($filter->active())<a href="{{ route('customers.index') }}">Wyczyść filtry</a>@endif
    </form>
    @if ($filter->active())
        <p class="muted">Filtr: {{ $filter->describe() }}@if ($filter->hasSiteFilters()) — wystarczy, że pasuje jedna witryna klienta; mail dostaną tylko pasujące witryny.@endif</p>
    @endif

    @if ($customers->isEmpty())
        <p class="muted">Brak klientów{{ $filter->active() ? ' spełniających kryteria' : '' }}.</p>
    @else
        <form method="get" action="{{ route('campaigns.create') }}" id="mass-mail" class="card" style="margin-bottom:1rem">
            @foreach ($filter->values as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <h2 style="margin-top:0;font-size:1.1rem">Wyślij mail do klientów</h2>
            <div class="filters" style="margin-bottom:0">
                <div class="field">
                    <label for="mm-template">Szablon maila</label>
                    <select id="mm-template" name="template" required>
                        @foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="mm-per-site">Klient z kilkoma witrynami</label>
                    <select id="mm-per-site" name="per_site">
                        @foreach (\App\Hub\Campaigns::PER_SITE as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn" name="scope" value="selected">Do zaznaczonych…</button>
                <button type="submit" class="btn secondary" name="scope" value="filter">Do wszystkich z filtra ({{ $customers->total() }})…</button>
            </div>
            <p class="hint">Najpierw zobaczysz podgląd, liczbę odbiorców i listę pominiętych. Nic nie wyjdzie bez potwierdzenia.</p>
        </form>

        <div class="table-wrap">
            <table>
                <caption class="sr-only">Klienci — {{ $customers->total() }} pozycji</caption>
                <thead><tr>
                    <th scope="col" class="check-cell"><input type="checkbox" id="check-all" aria-label="Zaznacz wszystkich na tej stronie"></th>
                    <th scope="col">Nazwa</th><th scope="col">E-mail</th><th scope="col">Witryny</th><th scope="col">Do zapłaty</th><th scope="col">Licencje</th>
                </tr></thead>
                <tbody>
                    @foreach ($customers as $customer)
                        <tr>
                            <td class="check-cell"><input type="checkbox" name="ids[]" value="{{ $customer->id }}" form="mass-mail" aria-label="Zaznacz: {{ $customer->name }}"></td>
                            <td><a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a></td>
                            <td>{{ $customer->email ?: '—' }}</td>
                            <td>{{ $customer->sites_count }}</td>
                            <td>@if ($customer->pending_orders_count)<span class="status status-pending">{{ $customer->pending_orders_count }}</span>@else 0 @endif</td>
                            <td>{{ $customer->licenses_count }}</td>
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
    var all = document.getElementById('check-all'); if (!all) return;
    all.addEventListener('change', function () {
        document.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = all.checked; });
    });
})();
</script>
@endpush
