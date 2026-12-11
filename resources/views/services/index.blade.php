@extends('layout')
@section('title', 'Usługi dodatkowe')
@section('content')
    <div class="page-head">
        <h1>Usługi dodatkowe</h1>
        <a class="btn" href="{{ route('services.create') }}">Dodaj usługę</a>
    </div>
    <p class="muted">Usługi klientów poza SektorCMS, np. Nextcloud albo poczta: opłaty i odnowienia, płatności, zgłoszenia i sprawdzanie działania co godzinę.</p>

    <form method="get" class="filter-bar" role="search" aria-label="Filtruj usługi dodatkowe">
        <div class="field field-wide">
            <label for="q">Szukaj</label>
            <input id="q" type="search" name="q" value="{{ $search }}" aria-describedby="q-hint">
            <span id="q-hint" class="hint">Nazwa, adres albo klient</span>
        </div>
        <div class="field">
            <label for="rodzaj">Rodzaj</label>
            <select id="rodzaj" name="rodzaj">
                <option value="">Wszystkie</option>
                @foreach (\App\Models\Service::KINDS as $key => $label)
                    <option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions"><button type="submit" class="btn secondary">Filtruj</button></div>
    </form>

    @if ($services->isEmpty())
        <p class="muted">Brak usług dodatkowych{{ $kind || $search !== '' ? ' spełniających kryteria' : '' }}.</p>
    @else
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Usługi dodatkowe — {{ $services->total() }} pozycji</caption>
                <thead><tr><th scope="col">Usługa</th><th scope="col">Rodzaj</th><th scope="col">Klient</th><th scope="col" class="num-cell">Opłaty</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($services as $service)
                        @php($issues = collect($service->issues())->where('level', '!=', 'info'))
                        <tr>
                            <td><a href="{{ route('services.show', $service) }}">{{ $service->name }}</a>@if ($service->host())<br><span class="muted">{{ $service->host() }}</span>@endif</td>
                            <td>{{ $service->kindLabel() }}</td>
                            <td><a href="{{ route('customers.show', $service->customer) }}">{{ $service->customer->name }}</a></td>
                            <td class="num-cell">{{ $service->subscriptions_count }}</td>
                            <td>
                                @if (! $service->monitor)<span class="dot dot-muted">Bez sprawdzania</span>
                                @elseif (! $service->health_checked_at)<span class="dot dot-muted">Jeszcze nie sprawdzono</span>
                                @elseif ($issues->isEmpty())<span class="dot dot-ok">Działa</span>
                                @else<span class="dot {{ $issues->contains('level', 'error') ? 'dot-danger' : 'dot-warn' }}">{{ $issues->first()['text'] }}</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $services->links() }}</div>
    @endif
@endsection
