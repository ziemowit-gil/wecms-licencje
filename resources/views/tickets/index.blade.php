@extends('layout')
@section('title', 'Helpdesk')
@section('content')
    <div class="page-head">
        <h1>Helpdesk</h1>
    </div>

    <p class="muted">
        Skrzynka {{ config('helpdesk.address') ?: '(adres nieustawiony)' }}:
        @if (! config('helpdesk.fetch_enabled'))
            <span class="dot dot-muted">pobieranie wyłączone</span>
        @elseif ($mailbox?->last_error)
            <span class="dot dot-danger">błąd pobierania: {{ $mailbox->last_error }}</span>
        @elseif ($mailbox?->fetched_at)
            <span class="dot dot-ok">pobrano {{ \Illuminate\Support\Carbon::parse($mailbox->fetched_at)->format('d.m.Y H:i') }}</span>
        @else
            <span class="dot dot-warn">jeszcze nie pobierano</span>
        @endif
        · wysyłka odpowiedzi:
        @if (config('helpdesk.send_enabled'))
            <span class="dot dot-ok">włączona</span>
        @else
            <span class="dot dot-warn">wyłączona{{ $queued ? ', w kolejce: '.$queued : '' }}</span>
        @endif
    </p>

    <nav class="section-nav" aria-label="Stan zgłoszeń">
        @foreach (['aktywne' => 'Aktywne ('.(($counts['open'] ?? 0) + ($counts['pending'] ?? 0)).')', 'open' => 'Otwarte ('.($counts['open'] ?? 0).')', 'pending' => 'Czekające na klienta ('.($counts['pending'] ?? 0).')', 'closed' => 'Zamknięte ('.($counts['closed'] ?? 0).')', 'wszystkie' => 'Wszystkie'] as $key => $label)
            <a href="{{ route('tickets.index', array_filter(['stan' => $key, 'klient' => $customerId, 'witryna' => $siteId, 'q' => $search])) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="get" class="filter-bar" role="search" aria-label="Filtruj zgłoszenia">
        <input type="hidden" name="stan" value="{{ $status }}">
        <div class="field field-wide">
            <label for="q">Szukaj</label>
            <input id="q" type="search" name="q" value="{{ $search }}" aria-describedby="q-hint">
            <span id="q-hint" class="hint">Temat, adres, nadawca albo numer</span>
        </div>
        <div class="field">
            <label for="klient">Klient</label>
            <select id="klient" name="klient">
                <option value="">Wszyscy</option>
                <option value="brak" @selected($customerId === 'brak')>Nieprzypisane</option>
                @foreach ($customers as $id => $name)
                    <option value="{{ $id }}" @selected((string) $customerId === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="witryna">Witryna</label>
            <select id="witryna" name="witryna">
                <option value="">Wszystkie</option>
                @foreach ($sites as $id => $domain)
                    <option value="{{ $id }}" @selected((string) $siteId === (string) $id)>{{ $domain }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn secondary">Filtruj</button>
            @if ($customerId || $siteId || $search !== '')<a href="{{ route('tickets.index', ['stan' => $status]) }}">Wyczyść</a>@endif
        </div>
    </form>

    @if ($tickets->isEmpty())
        <p class="muted">Brak zgłoszeń{{ $customerId || $siteId || $search !== '' ? ' spełniających kryteria' : '' }}.</p>
    @else
        @include('tickets._table', ['tickets' => $tickets, 'caption' => 'Zgłoszenia — '.$tickets->total().' pozycji'])
        <div class="pagination">{{ $tickets->links() }}</div>
    @endif
@endsection
