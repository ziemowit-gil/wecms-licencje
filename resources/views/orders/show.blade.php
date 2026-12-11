@extends('layout')
@section('title', 'Płatność '.$order->number)
@section('content')
    <div class="page-head">
        <h1>Płatność {{ $order->number }}</h1>
        <span class="status status-{{ $order->isOverdue() ? 'overdue' : $order->status }}">{{ $order->isOverdue() ? 'Po terminie' : $order->statusLabel() }}</span>
    </div>

    <div class="card">
        <dl class="details">
            <dt>Klient</dt><dd><a href="{{ route('customers.show', $order->customer) }}">{{ $order->customer->name }}</a></dd>
            @if ($order->site)<dt>Witryna</dt><dd><a href="{{ route('sites.show', $order->site) }}">{{ $order->site->domain }}</a></dd>@endif
            @if ($order->service)<dt>Usługa dodatkowa</dt><dd><a href="{{ route('services.show', $order->service) }}">{{ $order->service->label() }}</a></dd>@endif
            <dt>Źródło</dt><dd>{{ \App\Models\Order::SOURCES[$order->source] ?? $order->source }}, {{ $order->created_at->format('d.m.Y H:i') }}</dd>
            <dt>Termin płatności</dt><dd>{{ $order->due_on?->format('d.m.Y') ?? '—' }}</dd>
            @if ($order->paid_at)<dt>Opłacono</dt><dd>{{ $order->paid_at->format('d.m.Y') }} ({{ \App\Models\Order::METHODS[$order->payment_method] ?? $order->payment_method }})</dd>@endif
            <dt>Faktura</dt><dd>{{ $order->invoice_number ?: '—' }}
                @if ($order->invoice_external_id) <span class="muted">(Fakturownia)</span>@endif
                @if (\App\Hub\Invoicing::hasInvoice($order) && (\App\Hub\Invoicing::sellerConfigured() || $order->invoice_pdf_url))
                    — <a href="{{ route('pay.document', [$order->pay_token, 'faktura']) }}" target="_blank" rel="noopener">pokaż fakturę<span class="sr-only"> (nowa karta)</span></a>
                @endif</dd>
            @if ($order->status !== 'cancelled' && \App\Hub\Invoicing::sellerConfigured())
                <dt>Proforma</dt><dd><a href="{{ route('pay.document', [$order->pay_token, 'proforma']) }}" target="_blank" rel="noopener">pokaż proformę<span class="sr-only"> (nowa karta)</span></a></dd>
            @endif
            <dt>Link do płatności</dt><dd><a href="{{ $order->payUrl() }}">{{ $order->payUrl() }}</a></dd>
            @if ($order->notes)<dt>Uwagi</dt><dd>{!! nl2br(e($order->notes)) !!}</dd>@endif
        </dl>
    </div>

    @if (\App\Hub\Invoicing::hasInvoice($order) && ! $order->invoice_external_id && ($order->ksef_status || \App\Hub\Ksef\Ksef::configured()))
        <section class="card" aria-labelledby="ksef-h" style="margin-top:1.5rem">
            <h2 id="ksef-h" style="margin-top:0">KSeF</h2>
            <dl class="details">
                <dt>Stan</dt><dd><span class="status status-{{ ['accepted' => 'paid', 'rejected' => 'overdue', 'sent' => 'pending', 'queued' => 'pending'][$order->ksef_status] ?? 'cancelled' }}">{{ \App\Hub\Ksef\Ksef::STATUSES[$order->ksef_status] ?? 'nie wysłana' }}</span>
                    @if ($order->ksef_env && $order->ksef_env !== 'prod') <span class="muted">(środowisko {{ \App\Hub\Ksef\Ksef::ENVS[$order->ksef_env]['label'] }})</span>@endif</dd>
                @if ($order->ksef_number)<dt>Numer KSeF</dt><dd><code>{{ $order->ksef_number }}</code></dd>@endif
                @if ($order->ksef_sent_at)<dt>Wysłano</dt><dd>{{ $order->ksef_sent_at->format('d.m.Y H:i') }}</dd>@endif
                @if ($url = \App\Hub\Ksef\Ksef::verificationUrl($order))<dt>Weryfikacja</dt><dd><a href="{{ $url }}" target="_blank" rel="noopener">sprawdź w KSeF<span class="sr-only"> (nowa karta)</span></a></dd>@endif
                @if ($order->ksef_error)<dt>Błąd</dt><dd class="error-text">{{ $order->ksef_error }}</dd>@endif
            </dl>
            @if ($order->ksef_status !== 'accepted' && \App\Hub\Ksef\Ksef::configured())
                <form method="post" action="{{ route('orders.ksef', $order) }}">
                    @csrf
                    <button type="submit" class="btn secondary">{{ $order->ksef_status === 'sent' ? 'Sprawdź numer KSeF' : 'Wyślij do KSeF' }}</button>
                </form>
            @endif
        </section>
    @endif

    <h2>Pozycje</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Opis</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">VAT</th><th scope="col" class="num-cell">Brutto</th></tr></thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="num-cell">{{ \App\Hub\Money::format($item->netTotal()) }}</td>
                        <td class="num-cell">{{ \App\Hub\Invoicing::rateLabel($item->vat_rate) }}</td>
                        <td class="num-cell">{{ \App\Hub\Money::format($item->grossTotal()) }}</td>
                    </tr>
                @endforeach
                <tr><th scope="row">Razem</th><td class="num-cell">{{ \App\Hub\Money::format($order->total_net) }}</td><td></td><td class="num-cell"><strong>{{ $order->grossLabel() }}</strong></td></tr>
            </tbody>
        </table>
    </div>

    @if ($order->status === 'pending')
        <div class="two-col" style="margin-top:1.5rem">
            <form method="post" action="{{ route('orders.pay', $order) }}" class="card" novalidate>
                @csrf
                <h2 style="margin-top:0">Oznacz jako opłacone</h2>
                <p class="muted">Usługi z zamówienia zostaną przedłużone, a wersja płatna dostanie nowy klucz.</p>
                @include('partials.field', ['name' => 'payment_method', 'label' => 'Sposób', 'type' => 'select', 'required' => true, 'options' => \App\Models\Order::METHODS, 'value' => 'transfer'])
                @include('partials.field', ['name' => 'paid_on', 'label' => 'Data wpłaty', 'type' => 'date', 'required' => true, 'value' => today()->toDateString()])
                @include('partials.field', ['name' => 'invoice_number', 'label' => 'Numer faktury', 'value' => $order->invoice_number])
                <button type="submit" class="btn">Opłacone</button>
            </form>
            <form method="post" action="{{ route('orders.cancel', $order) }}" class="card" data-confirm="Anulować płatność {{ $order->number }}?">
                @csrf
                <h2 style="margin-top:0">Anuluj</h2>
                <p class="muted">Usługi zostają bez zmian.</p>
                <button type="submit" class="btn danger">Anuluj płatność</button>
            </form>
        </div>
    @elseif ($order->status === 'paid')
        @unless (\App\Hub\Invoicing::hasInvoice($order))
            <form method="post" action="{{ route('orders.issue-invoice', $order) }}" class="card" style="margin-top:1.5rem">
                @csrf
                <h2 style="margin-top:0">Faktura</h2>
                <p class="muted">{{ \App\Hub\Invoicing::fakturowniaConfigured() ? 'Faktura powstanie w Fakturowni (stamtąd trafi do KSeF, jeśli masz to włączone).' : 'Faktura dostanie kolejny numer '.\App\Hub\Invoicing::localPrefix().'/nr/rok i będzie do pobrania ze strony płatności.' }}</p>
                <button type="submit" class="btn">Wystaw fakturę</button>
            </form>
        @endunless
        <form method="post" action="{{ route('orders.invoice', $order) }}" class="card" style="margin-top:1.5rem" novalidate>
            @csrf
            @include('partials.field', ['name' => 'invoice_number', 'label' => 'Numer faktury', 'value' => $order->invoice_number])
            <button type="submit" class="btn secondary">Zapisz numer faktury</button>
        </form>
    @endif
@endsection
