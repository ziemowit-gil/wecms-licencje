@extends('layout')
@section('title', 'Wysyłka #'.$campaign->id)
@section('content')
    <p><a href="{{ route('campaigns.index') }}">← Korespondencja</a></p>
    <div class="page-head">
        <h1>Wysyłka #{{ $campaign->id }}: {{ $campaign->template_name }}</h1>
        @if ($pending)
            <form method="post" action="{{ route('campaigns.send-now', $campaign) }}">
                @csrf
                <button type="submit" class="btn">Wyślij następną partię teraz ({{ $pending }} czeka)</button>
            </form>
        @endif
    </div>

    <div class="card" style="margin-bottom:1.5rem">
        <dl class="details">
            <dt>Stan</dt><dd>{{ $campaign->statusLabel() }}@if ($campaign->finished_at) ({{ $campaign->finished_at->format('d.m.Y H:i') }})@endif</dd>
            <dt>Kto i kiedy</dt><dd>{{ $campaign->user?->name ?? '—' }}, {{ $campaign->created_at->format('d.m.Y H:i') }}</dd>
            <dt>Szablon</dt><dd>@if ($campaign->template)<a href="{{ route('mail-templates.edit', $campaign->template) }}">{{ $campaign->template_name }}</a>@else {{ $campaign->template_name }} (usunięty) @endif</dd>
            <dt>Odbiorcy</dt><dd>{{ $campaign->scope === 'selected' ? 'zaznaczeni klienci' : 'wszyscy z filtra' }}; {{ \App\Hub\Campaigns::PER_SITE[$campaign->per_site] ?? $campaign->per_site }}</dd>
            <dt>Filtr</dt><dd>{{ $campaign->filters['label'] ?? '—' }}</dd>
            <dt>Stopka automatyczna</dt><dd>{{ $campaign->with_footer ? 'tak' : 'nie' }}</dd>
            <dt>Wynik</dt><dd>wysłane {{ $campaign->sent }}, czeka {{ $pending }}, pominięte {{ $campaign->skipped }}, błędy {{ $campaign->failed }}</dd>
        </dl>
    </div>

    <div class="table-wrap">
        <table>
            <caption class="sr-only">Odbiorcy wysyłki</caption>
            <thead><tr><th scope="col">Klient</th><th scope="col">Witryna</th><th scope="col">E-mail</th><th scope="col">Temat</th><th scope="col">Stan</th></tr></thead>
            <tbody>
                @foreach ($recipients as $r)
                    <tr>
                        <td>@if ($r->customer_id)<a href="{{ route('customers.show', $r->customer_id) }}">{{ $r->customer_name }}</a>@else {{ $r->customer_name }} @endif</td>
                        <td>{{ $r->site?->domain ?? '—' }}</td>
                        <td>{{ $r->email ?? '—' }}</td>
                        <td>{{ $r->subject ?? '—' }}</td>
                        <td><span class="status status-{{ $r->statusClass() }}">{{ $r->statusLabel() }}</span>
                            @if ($r->sent_at) <span class="muted">{{ $r->sent_at->format('d.m H:i') }}</span>@endif
                            @if ($r->reason)<br><span class="muted">{{ $r->reason }}</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="pagination">{{ $recipients->links() }}</div>
@endsection
