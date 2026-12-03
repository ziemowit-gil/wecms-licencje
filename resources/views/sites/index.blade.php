@extends('layout')
@section('title', 'Witryny')
@section('content')
    <div class="page-head">
        <h1>Witryny</h1>
        <a class="btn" href="{{ route('sites.create') }}">Dodaj witrynę</a>
    </div>
    @if (config('hub.public_tokens'))
        <p class="muted">Wersja bezpłatna: organizacje same rejestrują instalację i dostają token na publicznej stronie
            <a href="{{ route('free-token.show') }}">{{ route('free-token.show') }}</a> (witryny z notatką „Wersja bezpłatna”).</p>
    @endif

    <form method="get" class="filters" role="search" aria-label="Filtruj witryny">
        <div class="field">
            <label for="q">Szukaj</label>
            <input id="q" type="search" name="q" value="{{ $search }}" aria-describedby="q-hint">
            <span id="q-hint" class="hint">Nazwa lub domena</span>
        </div>
        <div class="field">
            <label for="hosting">Hosting</label>
            <select id="hosting" name="hosting">
                <option value="">Wszystkie</option>
                @foreach (\App\Models\Site::HOSTING as $key => $label)
                    <option value="{{ $key }}" @selected($hosting === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn secondary">Filtruj</button>
    </form>

    @if ($sites->isEmpty())
        <p class="muted">Brak witryn{{ $search || $hosting ? ' spełniających kryteria' : '' }}.</p>
    @else
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Witryny — {{ $sites->total() }} pozycji</caption>
                <thead><tr><th scope="col">Witryna</th><th scope="col">Klient</th><th scope="col">Hosting</th><th scope="col">Usługi</th><th scope="col">Połączenie z CMS</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($sites as $site)
                        <tr>
                            <td><a href="{{ route('sites.show', $site) }}">{{ $site->name }}</a><br><span class="muted">{{ $site->domain }}</span></td>
                            <td><a href="{{ route('customers.show', $site->customer) }}">{{ $site->customer->name }}</a></td>
                            <td>{{ $site->hostingLabel() }}@if ($site->server) <span class="muted">({{ $site->server }})</span>@endif</td>
                            <td>@if ($site->permanent)pełna na stałe@else{{ $site->subscriptions_count }}@endif</td>
                            <td><span class="status status-{{ $site->connectionState() }}">{{ $site->connectionLabel() }}</span></td>
                            @php($issues = collect($site->issues())->where('level', '!=', 'info'))
                            <td>@if ($issues->isEmpty())<span class="status status-connected">W porządku</span>@else<span class="status {{ $issues->contains('level', 'error') ? 'status-expired' : 'status-pending' }}">{{ $issues->count() }} {{ $issues->count() === 1 ? 'uwaga' : ($issues->count() < 5 ? 'uwagi' : 'uwag') }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $sites->links() }}</div>
    @endif
@endsection
