@php
    $isInvoice = $kind === 'faktura';
    $title = $isInvoice ? 'Faktura '.$order->invoice_number : 'Faktura proforma '.$order->number;
    $issued = $isInvoice ? $order->invoice_issued_on : $order->created_at;
    $seller = config('hub.seller');
    $m = fn (int $g) => \App\Hub\Money::format($g);
@endphp
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}">
</head>
<body class="doc-body">
<main id="main" class="doc">
    <p class="doc-print no-print"><button type="button" class="btn" onclick="window.print()">Drukuj lub zapisz jako PDF</button></p>

    <header class="doc-head">
        <h1>{{ $isInvoice ? 'Faktura' : 'Faktura proforma' }} <span>nr {{ $isInvoice ? $order->invoice_number : $order->number }}</span></h1>
        <dl class="doc-dates">
            <dt>Data wystawienia</dt><dd>{{ $issued->format('d.m.Y') }}</dd>
            @if ($isInvoice)<dt>Data sprzedaży</dt><dd>{{ ($order->paid_at ?? $issued)->format('d.m.Y') }}</dd>@endif
            @if ($seller['place'])<dt>Miejsce wystawienia</dt><dd>{{ $seller['place'] }}</dd>@endif
        </dl>
    </header>

    <div class="doc-parties">
        <section aria-labelledby="doc-seller">
            <h2 id="doc-seller">Sprzedawca</h2>
            <p><strong>{{ $seller['name'] }}</strong><br>{{ $seller['address'] }}@if ($seller['nip'])<br>NIP: {{ $seller['nip'] }}@endif</p>
        </section>
        <section aria-labelledby="doc-buyer">
            <h2 id="doc-buyer">Nabywca</h2>
            <p><strong>{{ $order->customer->name }}</strong>@if ($order->customer->address)<br>{!! nl2br(e($order->customer->address)) !!}@endif
                @if ($order->customer->nip)<br>NIP: {{ $order->customer->nip }}@endif</p>
        </section>
    </div>

    <table class="doc-table">
        <caption class="sr-only">Pozycje</caption>
        <thead>
            <tr><th scope="col">Lp.</th><th scope="col">Nazwa</th><th scope="col" class="num-cell">Ilość</th><th scope="col" class="num-cell">Cena netto</th>
                <th scope="col" class="num-cell">Wartość netto</th><th scope="col" class="num-cell">VAT</th><th scope="col" class="num-cell">Wartość brutto</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $item->description }}</td><td class="num-cell">{{ $item->quantity }} szt.</td>
                    <td class="num-cell">{{ $m($item->unit_net) }}</td><td class="num-cell">{{ $m($item->netTotal()) }}</td>
                    <td class="num-cell">{{ $item->vat_rate }}%</td><td class="num-cell">{{ $m($item->grossTotal()) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="doc-table doc-vat">
        <caption>Podsumowanie VAT</caption>
        <thead><tr><th scope="col">Stawka</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">VAT</th><th scope="col" class="num-cell">Brutto</th></tr></thead>
        <tbody>
            @foreach (\App\Hub\Invoicing::vatSummary($order) as $rate => [$net, $vat, $gross])
                <tr><td>{{ $rate }}%</td><td class="num-cell">{{ $m($net) }}</td><td class="num-cell">{{ $m($vat) }}</td><td class="num-cell">{{ $m($gross) }}</td></tr>
            @endforeach
            <tr><th scope="row">Razem</th><td class="num-cell">{{ $m($order->total_net) }}</td><td class="num-cell">{{ $m($order->total_gross - $order->total_net) }}</td><td class="num-cell"><strong>{{ $m($order->total_gross) }}</strong></td></tr>
        </tbody>
    </table>

    <div class="doc-pay">
        @if ($isInvoice || $order->status === 'paid')
            <p class="doc-total">Zapłacono: {{ $m($order->total_gross) }}@if ($order->paid_at) <span>({{ $order->paid_at->format('d.m.Y') }}, {{ \App\Models\Order::METHODS[$order->payment_method] ?? $order->payment_method }})</span>@endif</p>
        @else
            <p class="doc-total">Do zapłaty: {{ $m($order->total_gross) }}</p>
            <dl class="details">
                @if ($order->due_on)<dt>Termin płatności</dt><dd>{{ $order->due_on->format('d.m.Y') }}</dd>@endif
                @if (config('hub.bank.account'))<dt>Konto</dt><dd>{{ config('hub.bank.account') }}</dd>@endif
                <dt>Tytuł przelewu</dt><dd>{{ $order->number }}</dd>
                <dt>Płatność online</dt><dd>{{ $order->payUrl() }}</dd>
            </dl>
        @endif
    </div>

    @if ($seller['vat_note'])<p>{{ $seller['vat_note'] }}</p>@endif
    @unless ($isInvoice)<p class="muted">Faktura proforma nie jest fakturą VAT. Fakturę wystawimy po zaksięgowaniu wpłaty.</p>@endunless
    @if ($order->site)<p class="muted">Dotyczy witryny {{ $order->site->domain }}, zamówienie {{ $order->number }}.</p>@endif
</main>
</body>
</html>
