@extends('layout')
@section('title', $service->name)
@section('content')
    <p><a href="{{ route('services.index') }}">← Usługi dodatkowe</a></p>
    <div class="page-head">
        <h1>{{ $service->name }}</h1>
        <div class="actions">
            <a class="btn secondary" href="{{ route('services.edit', $service) }}">Edytuj</a>
            <a class="btn" href="{{ route('orders.create', ['service' => $service->id]) }}">Nowa płatność</a>
        </div>
    </div>

    <div class="two-col">
        <section class="card" aria-labelledby="dane-h">
            <h2 id="dane-h" class="sub-h">Dane</h2>
            <dl class="details">
                <dt>Rodzaj</dt><dd>{{ $service->kindLabel() }}</dd>
                <dt>Klient</dt><dd><a href="{{ route('customers.show', $service->customer) }}">{{ $service->customer->name }}</a></dd>
                <dt>Adres</dt><dd>@if ($service->url)<a href="{{ $service->url }}" rel="noopener">{{ $service->url }}</a>@else — @endif</dd>
                @if ($service->server)<dt>Serwer</dt><dd>{{ $service->server }}</dd>@endif
                @if ($service->path)<dt>Katalog</dt><dd><code>{{ $service->path }}</code></dd>@endif
                @if ($service->notes)<dt>Notatki</dt><dd>{!! nl2br(e($service->notes)) !!}</dd>@endif
            </dl>
        </section>

        <section class="card" aria-labelledby="stan-h">
            <h2 id="stan-h" class="sub-h">Stan</h2>
            @php($issues = collect($service->issues())->where('level', '!=', 'info'))
            @if (! $service->monitor)
                <p class="dot dot-muted">Sprawdzanie wyłączone.</p>
            @elseif (! $service->health)
                <p class="dot dot-muted">Jeszcze nie sprawdzono.</p>
            @elseif ($issues->isEmpty())
                <p class="dot dot-ok">Działa.</p>
            @else
                <ul class="issues">
                    @foreach ($issues as $issue)<li class="lvl-{{ $issue['level'] }}"><strong>{{ $issue['level'] === 'error' ? 'Błąd' : 'Uwaga' }}:</strong> {{ $issue['text'] }}</li>@endforeach
                </ul>
            @endif
            @if ($service->health)
                <dl class="details">
                    <dt>Strona</dt><dd>{{ \App\Hub\SiteHealth::httpLabel($service->health['http'] ?? null) }}@if (! empty($service->health['ms'])), {{ $service->health['ms'] }} ms @endif</dd>
                    <dt>Certyfikat SSL</dt><dd>{{ ! empty($service->health['ssl_expires_at']) ? 'ważny do '.date('d.m.Y', strtotime($service->health['ssl_expires_at'])) : '—' }}</dd>
                    @if (! empty($service->health['nextcloud']['version']))<dt>Nextcloud</dt><dd>{{ $service->health['nextcloud']['version'] }}</dd>@endif
                    <dt>Sprawdzono</dt><dd>{{ $service->health_checked_at?->format('d.m.Y H:i') }}</dd>
                </dl>
            @endif
            @if ($service->url)
                <form method="post" action="{{ route('services.check', $service) }}" style="margin-top:1rem">
                    @csrf
                    <button type="submit" class="btn secondary">Sprawdź teraz</button>
                </form>
            @endif
        </section>
    </div>

    <h2 id="oplaty">Opłaty</h2>
    @include('subscriptions._table', ['subs' => $service->subscriptions, 'storeUrl' => route('subscriptions.store-service', $service), 'emptyText' => 'Usługa nie ma jeszcze opłat.'])

    <h2>Płatności</h2>
    @if ($orders->isEmpty())
        <p class="muted">Brak płatności za tę usługę.</p>
    @else
        @include('orders.table', ['orders' => $orders, 'showSite' => false])
    @endif

    <h2>Zgłoszenia</h2>
    @if ($tickets->isEmpty())
        <p class="muted">Brak zgłoszeń dotyczących tej usługi.</p>
    @else
        @include('tickets._table', ['tickets' => $tickets, 'caption' => 'Zgłoszenia dotyczące usługi', 'hideCustomer' => true])
    @endif

    @unless ($service->subscriptions->isNotEmpty() || $orders->isNotEmpty())
        <form method="post" action="{{ route('services.destroy', $service) }}" style="margin-top:2rem" data-confirm="Usunąć usługę {{ $service->name }}?">
            @csrf @method('delete')
            <button type="submit" class="btn danger">Usuń usługę</button>
        </form>
    @endunless
@endsection
