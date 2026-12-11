@extends('layout')
@section('title', $customer->name)
@section('content')
    <div class="page-head">
        <h1>{{ $customer->name }}</h1>
        <div class="actions">
            <a class="btn secondary" href="{{ route('customers.edit', $customer) }}">Edytuj dane</a>
            <a class="btn secondary" href="{{ route('licenses.create', ['customer' => $customer->id]) }}">Wystaw klucz</a>
            <a class="btn" href="{{ route('sites.create', ['customer' => $customer->id]) }}">Dodaj witrynę</a>
        </div>
    </div>

    <div class="card">
        <dl class="details">
            <dt>Osoba kontaktowa</dt><dd>{{ $customer->contact_person ?? '—' }}</dd>
            <dt>E-mail</dt><dd>@if ($customer->email)<a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a>@else — @endif</dd>
            <dt>NIP</dt><dd>{{ $customer->nip ?? '—' }}</dd>
            @if ($customer->address)<dt>Adres</dt><dd>{!! nl2br(e($customer->address)) !!}</dd>@endif
            @if ($customer->notes)<dt>Notatki</dt><dd>{!! nl2br(e($customer->notes)) !!}</dd>@endif
        </dl>
    </div>

    <h2>Zgłoszenia</h2>
    @if ($tickets->isEmpty())
        <p class="muted">Klient nie ma zgłoszeń w helpdesku.</p>
    @else
        @include('tickets._table', ['tickets' => $tickets, 'caption' => 'Zgłoszenia klienta', 'hideCustomer' => true])
        <p><a href="{{ route('tickets.index', ['stan' => 'wszystkie', 'klient' => $customer->id]) }}">Wszystkie zgłoszenia klienta</a></p>
    @endif

    @if (\App\Hub\Helpdesk::configured())
        <h2>Historia w FreeScout</h2>
        @if ($customer->helpdesk)
            <p><a href="{{ $customer->helpdesk['url'] }}" rel="noopener">{{ $customer->helpdesk['code'] }} — {{ $customer->helpdesk['name'] }}</a>
                — otwarte zgłoszenia: <strong>{{ $customer->openTickets() }}</strong>
                <span class="muted">(stan z {{ $customer->helpdesk_synced_at?->format('d.m.Y H:i') }})</span></p>
            @if (! empty($customer->helpdesk['tickets']))
                <div class="table-wrap">
                    <table>
                        <caption class="sr-only">Otwarte zgłoszenia klienta</caption>
                        <thead><tr><th scope="col">Numer</th><th scope="col">Temat</th><th scope="col">Stan</th><th scope="col">Ostatnia zmiana</th></tr></thead>
                        <tbody>
                            @foreach ($customer->helpdesk['tickets'] as $t)
                                <tr>
                                    <td><a href="{{ $t['url'] }}" rel="noopener">{{ $t['number'] }}</a></td>
                                    <td>{{ $t['subject'] }}</td>
                                    <td><span class="status status-{{ $t['status'] === 'pending' ? 'pending' : 'active' }}">{{ $t['status'] === 'pending' ? 'Oczekuje' : 'Otwarte' }}</span></td>
                                    <td>{{ $t['updated_at'] ? \Illuminate\Support\Carbon::parse($t['updated_at'])->timezone(config('app.timezone'))->format('d.m.Y H:i') : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @else
            <p class="muted">Nie znaleźliśmy tego klienta w helpdesku. Wpisz jego numer (np. K-01) w danych klienta albo uzupełnij NIP lub e-mail.</p>
        @endif
        <form method="post" action="{{ route('customers.helpdesk-sync') }}" style="margin-bottom:1.5rem">
            @csrf
            <button type="submit" class="btn secondary">Odśwież z FreeScout</button>
        </form>
    @endif

    <h2>Witryny</h2>
    @if ($customer->sites->isEmpty())
        <p class="muted">Klient nie ma jeszcze witryn.</p>
    @else
        <ul>
            @foreach ($customer->sites as $site)
                <li><a href="{{ route('sites.show', $site) }}">{{ $site->name }}</a> — {{ $site->domain }} ({{ $site->hostingLabel() }})</li>
            @endforeach
        </ul>
    @endif

    <h2>Usługi dodatkowe</h2>
    @if ($customer->services->isEmpty())
        <p class="muted">Klient nie ma usług dodatkowych (np. Nextcloud, poczta).</p>
    @else
        <ul>
            @foreach ($customer->services as $service)
                @php($issues = collect($service->issues())->where('level', '!=', 'info'))
                <li><a href="{{ route('services.show', $service) }}">{{ $service->name }}</a> — {{ $service->kindLabel() }}@if ($service->host()), {{ $service->host() }}@endif
                    @if ($service->monitor && $service->health_checked_at)
                        · <span class="dot {{ $issues->isEmpty() ? 'dot-ok' : ($issues->contains('level', 'error') ? 'dot-danger' : 'dot-warn') }}">{{ $issues->isEmpty() ? 'działa' : $issues->first()['text'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    <p><a class="btn secondary" href="{{ route('services.create', ['customer' => $customer->id]) }}">Dodaj usługę dodatkową</a></p>

    <h2>Korespondencja z panelu</h2>
    @if ($mails->isEmpty())
        <p class="muted">Z panelu nie wysłano jeszcze maili do tego klienta.</p>
    @else
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Maile wysłane do klienta z panelu</caption>
                <thead><tr><th scope="col">Kiedy</th><th scope="col">Temat</th><th scope="col">Witryna</th><th scope="col">Kto</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($mails as $m)
                        <tr>
                            <td><time datetime="{{ ($m->sent_at ?? $m->created_at)->toIso8601String() }}">{{ ($m->sent_at ?? $m->created_at)->format('d.m.Y H:i') }}</time></td>
                            <td>{{ $m->subject ?? $m->campaign->template_name }} <a href="{{ route('campaigns.show', $m->mail_campaign_id) }}" class="muted">(wysyłka #{{ $m->mail_campaign_id }})</a></td>
                            <td>{{ $m->site?->domain ?? '—' }}</td>
                            <td>{{ $m->campaign->user?->name ?? '—' }}</td>
                            <td><span class="status status-{{ $m->statusClass() }}">{{ $m->statusLabel() }}</span>@if ($m->reason)<br><span class="muted">{{ $m->reason }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>Płatności</h2>
    @include('orders.table', ['orders' => $customer->orders, 'showSite' => true])

    <h2>Klucze SektorCMS</h2>
    @if ($customer->licenses->isEmpty())
        <p class="muted">Klient nie ma jeszcze kluczy.</p>
        <form method="post" action="{{ route('customers.destroy', $customer) }}"
              data-confirm="Usunąć klienta {{ $customer->name }}?">
            @csrf @method('delete')
            <button type="submit" class="btn danger">Usuń klienta</button>
        </form>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Domena</th><th scope="col">Edycja</th><th scope="col">Ważna do</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($customer->licenses as $license)
                        <tr>
                            <td><a href="{{ route('licenses.show', $license) }}">{{ $license->domain }}</a> <span class="muted">#{{ $license->id }}</span></td>
                            <td>{{ $license->editionLabel() }}</td>
                            <td>{{ $license->expires_on?->format('d.m.Y') ?? 'bezterminowo' }}</td>
                            <td>@include('partials.status')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
