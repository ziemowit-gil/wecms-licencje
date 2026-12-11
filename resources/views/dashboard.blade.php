@extends('layout')
@section('title', 'Pulpit')
@section('content')
    <div class="page-head">
        <h1>Pulpit</h1>
        <div class="actions">
            <a class="btn secondary" href="{{ route('licenses.create') }}">Wystaw klucz SektorCMS</a>
            <a class="btn" href="{{ route('sites.create') }}">Dodaj witrynę</a>
        </div>
    </div>

    @unless ($signerReady)
        <div class="alert warn" role="status">
            Brak klucza prywatnego — wystawianie licencji nie zadziała. Wygeneruj go poleceniem
            <code>php artisan licencje:keypair</code> albo wskaż istniejący w <code>LICENSE_PRIVATE_KEY_PATH</code>.
        </div>
    @endunless

    <h2 class="sr-only">Podsumowanie</h2>
    <div class="grid" style="margin-bottom:1rem">
        <a class="stat" href="{{ route('sites.index') }}"><span class="num">{{ $sites }}</span><span class="label">Witryny ({{ $ownHosting }} u nas)</span></a>
        <a class="stat" href="{{ route('orders.index', ['status' => 'pending']) }}"><span class="num">{{ $pendingOrders->count() }}</span><span class="label">Płatności do zapłaty</span></a>
        <a class="stat" href="{{ route('orders.index', ['status' => 'pending']) }}"><span class="num" style="font-size:1.4rem">{{ \App\Hub\Money::format((int) $pendingOrders->sum('total_gross')) }}</span><span class="label">Do zapłaty brutto</span></a>
        <a class="stat" href="{{ route('sites.index') }}"><span class="num">{{ $expiringSubs->count() }}</span><span class="label">Usługi do odnowienia</span></a>
        <a class="stat" href="{{ route('tickets.index', ['stan' => 'open']) }}"><span class="num">{{ $openTickets }}</span><span class="label">Zgłoszenia czekające na odpowiedź</span></a>
    </div>

    <h2>Wymaga uwagi</h2>
    @if ($attention->isEmpty())
        <p class="status status-connected">Wszystkie instalacje w porządku.</p>
    @else
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Instalacje z problemami</caption>
                <thead><tr><th scope="col">Witryna lub usługa</th><th scope="col">Co się dzieje</th></tr></thead>
                <tbody>
                    @foreach ($attention as $row)
                        <tr>
                            <td>@if (isset($row['service']))<a href="{{ route('services.show', $row['service']) }}">{{ $row['service']->label() }}</a><br><span class="muted">{{ $row['service']->kindLabel() }} · {{ $row['service']->customer->name }}</span>@else<a href="{{ route('sites.show', $row['site']) }}">{{ $row['site']->domain }}</a><br><span class="muted">{{ $row['site']->customer->name }}</span>@endif</td>
                            <td><ul class="issues">@foreach ($row['issues'] as $issue)<li class="lvl-{{ $issue['level'] }}">{{ $issue['text'] }}</li>@endforeach</ul></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <h2>Klucze SektorCMS</h2>
    <div class="grid">
        @foreach (\App\Models\License::STATUSES as $key => $label)
            <a class="stat" href="{{ route('licenses.index', ['status' => $key]) }}">
                <span class="num">{{ $counts[$key] }}</span>
                <span class="label">{{ $label }}</span>
            </a>
        @endforeach
        <a class="stat" href="{{ route('customers.index') }}">
            <span class="num">{{ $customers }}</span>
            <span class="label">Klienci</span>
        </a>
    </div>

    <h2>Usługi kończące się w ciągu {{ config('hub.renewal_days') }} dni</h2>
    @if ($expiringSubs->isEmpty())
        <p class="muted">Żadna usługa nie kończy się w najbliższym czasie.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Witryna lub usługa dodatkowa</th><th scope="col">Usługa</th><th scope="col">Do</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($expiringSubs as $sub)
                        <tr><td><a href="{{ $sub->ownerUrl() }}">{{ $sub->ownerLabel() }}</a></td><td>{{ $sub->product->name }}</td><td>{{ $sub->expires_on->format('d.m.Y') }}</td><td><span class="status status-{{ $sub->status() }}">{{ $sub->statusLabel() }}</span></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>Płatności do zapłaty</h2>
    @include('orders.table', ['orders' => $pendingOrders, 'showSite' => true])


    <h2>Klucze SektorCMS wygasające w ciągu {{ config('licensing.expiring_days') }} dni</h2>
    @if ($expiring->isEmpty())
        <p class="muted">Żadna licencja nie wygasa w najbliższym czasie.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Domena</th><th scope="col">Klient</th><th scope="col">Edycja</th><th scope="col">Ważna do</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
                <tbody>
                    @foreach ($expiring as $license)
                        <tr>
                            <td><a href="{{ route('licenses.show', $license) }}">{{ $license->domain }}</a></td>
                            <td>{{ $license->customer->name }}</td>
                            <td>{{ $license->editionLabel() }}</td>
                            <td>{{ $license->expires_on->format('d.m.Y') }}</td>
                            <td><a href="{{ route('licenses.renew-form', $license) }}">Przedłuż<span class="sr-only"> licencję {{ $license->domain }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>Ostatnie zmiany</h2>
    @include('partials.activities', ['activities' => $activities])
@endsection
