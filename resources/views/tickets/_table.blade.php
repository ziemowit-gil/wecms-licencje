{{-- Tabela zgłoszeń: $tickets, $caption; opcjonalnie $hideCustomer --}}
<div class="table-wrap">
    <table>
        <caption class="sr-only">{{ $caption }}</caption>
        <thead><tr>
            <th scope="col">Nr</th><th scope="col">Temat</th><th scope="col">Stan</th>
            @unless ($hideCustomer ?? false)<th scope="col">Klient</th>@endunless
            <th scope="col">Dotyczy</th><th scope="col">Ostatnia wiadomość</th>
        </tr></thead>
        <tbody>
            @foreach ($tickets as $t)
                <tr>
                    <td>#{{ $t->id }}</td>
                    <td><a href="{{ route('tickets.show', $t) }}">{{ $t->subject }}</a><br><span class="muted">{{ $t->requester_name ? $t->requester_name.' · ' : '' }}{{ $t->requester_email }}</span></td>
                    <td><span class="dot {{ $t->statusDot() }}">{{ $t->statusLabel() }}</span></td>
                    @unless ($hideCustomer ?? false)
                        <td>@if ($t->customer)<a href="{{ route('customers.show', $t->customer) }}">{{ $t->customer->name }}</a>@else<span class="muted">nieprzypisane</span>@endif</td>
                    @endunless
                    <td>
                        @if ($t->site)<a href="{{ route('sites.show', $t->site) }}">{{ $t->site->domain }}</a>@endif
                        @if ($t->service)<a href="{{ route('services.show', $t->service) }}">{{ $t->service->label() }}</a>@endif
                        @if ($t->subscription)<br><span class="muted">{{ $t->subscription->product?->name }}</span>@endif
                        @if (! $t->site && ! $t->service && ! $t->subscription)<span class="muted">—</span>@endif
                    </td>
                    <td>@if ($t->last_message_at)<time datetime="{{ $t->last_message_at->toIso8601String() }}">{{ $t->last_message_at->format('d.m.Y H:i') }}</time>@else — @endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
