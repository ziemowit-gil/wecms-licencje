@php
    $isInvoice = $kind === 'faktura';
    $number = $isInvoice ? $order->invoice_number : $order->number;
    $title = ($isInvoice ? 'Faktura ' : 'Faktura proforma ').$number;
    $issued = $isInvoice ? $order->invoice_issued_on : $order->created_at;
    $seller = config('hub.seller');
    $m = fn (int $g) => \App\Hub\Money::format($g);
    $paid = $isInvoice || $order->status === 'paid';
    $ksefUrl = $isInvoice ? \App\Hub\Ksef\Ksef::verificationUrl($order) : null;
    $customer = $order->customer;
@endphp
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css').'?v='.filemtime(public_path('css/panel.css')) }}">
    <style>
        body.inv-body { background: #eceae4; color: #1d1d1a; font-family: Montserrat, system-ui, sans-serif; margin: 0; }
        .inv-toolbar { max-width: 56rem; margin: 1.5rem auto 0; padding: 0 1rem; display: flex; justify-content: flex-end; }
        .inv { max-width: 56rem; margin: 1rem auto 2rem; background: #fff; padding: 3rem 3.25rem 2.5rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .inv-top { display: grid; grid-template-columns: 1fr auto; gap: 2rem; align-items: start; }
        .inv-brand { font-size: 1.15rem; font-weight: 800; line-height: 1.3; margin: 0; }
        .inv-brand small { display: block; font-size: .85rem; font-weight: 400; color: #4a4a45; margin-top: .3rem; line-height: 1.5; }
        .inv-kind { text-align: right; }
        .inv-kind p { margin: 0; font-size: .78rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #1559d6; }
        .inv-kind h1 { margin: .2rem 0 0; font-size: 1.9rem; font-weight: 800; line-height: 1.1; }
        .inv-pill { display: inline-block; margin-top: .6rem; padding: .25rem .7rem; border-radius: 999px; font-size: .8rem; font-weight: 700; }
        .inv-pill.paid { background: #e7f4ea; color: #1e6b34; }
        .inv-pill.due { background: #fff3df; color: #7a4a00; }
        .inv-accent { height: 6px; background: linear-gradient(90deg, #1559d6 0 70%, #ea8f00 70% 100%); margin: 2rem 0 1.75rem; border-radius: 3px; }
        .inv-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: 1rem; margin: 0 0 2rem; }
        .inv-meta div { background: #f6f6f3; padding: .75rem 1rem; border-radius: 6px; }
        .inv-meta dt { font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #4a4a45; }
        .inv-meta dd { margin: .2rem 0 0; font-weight: 700; }
        .inv-parties { display: grid; grid-template-columns: 1fr 1fr; gap: 2.5rem; margin-bottom: 2.25rem; }
        .inv-parties h2 { font-size: .75rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #1559d6; margin: 0 0 .5rem; }
        .inv-parties p { margin: 0; line-height: 1.6; }
        .inv-parties strong { font-size: 1.05rem; }
        .inv-table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        .inv-table th { background: #1d1d1a; color: #fff; font-size: .75rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; padding: .65rem .75rem; text-align: left; }
        .inv-table th:first-child { border-radius: 6px 0 0 6px; }
        .inv-table th:last-child { border-radius: 0 6px 6px 0; }
        .inv-table td { padding: .85rem .75rem; border-bottom: 1px solid #e3e2dc; vertical-align: top; }
        .inv-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .inv-table td.lp { color: #4a4a45; width: 2.5rem; }
        .inv-sum { display: grid; grid-template-columns: 1fr minmax(17rem, 22rem); gap: 2rem; margin-top: 1.75rem; align-items: start; }
        .inv-vat { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .inv-vat caption { text-align: left; font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #4a4a45; padding-bottom: .4rem; }
        .inv-vat th, .inv-vat td { padding: .35rem .5rem; border-bottom: 1px solid #e3e2dc; text-align: right; font-variant-numeric: tabular-nums; }
        .inv-vat th:first-child, .inv-vat td:first-child { text-align: left; }
        .inv-vat thead th { font-weight: 700; color: #4a4a45; }
        .inv-total { background: #1559d6; color: #fff; border-radius: 8px; padding: 1.25rem 1.5rem; }
        .inv-total dl { display: grid; grid-template-columns: 1fr auto; gap: .3rem 1rem; margin: 0; font-variant-numeric: tabular-nums; }
        .inv-total dd { margin: 0; text-align: right; }
        .inv-total .grand { font-size: 1.5rem; font-weight: 800; padding-top: .5rem; margin-top: .35rem; border-top: 1px solid rgba(255,255,255,.45); }
        .inv-total p { margin: .75rem 0 0; font-size: .85rem; }
        .inv-pay { margin-top: 2rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: .4rem 2rem; font-size: .9rem; }
        .inv-pay dt { font-weight: 700; }
        .inv-pay dd { margin: 0 0 .5rem; word-break: break-word; }
        .inv-foot { display: grid; grid-template-columns: 1fr auto; gap: 2rem; align-items: end; margin-top: 2.5rem; padding-top: 1.5rem; border-top: 1px solid #e3e2dc; font-size: .85rem; color: #4a4a45; }
        .inv-foot p { margin: 0 0 .4rem; }
        .inv-qr { text-align: center; color: #1d1d1a; }
        .inv-qr svg { display: block; width: 8.5rem; height: 8.5rem; margin: 0 auto .4rem; }
        .inv-qr span { display: block; font-size: .7rem; font-weight: 700; word-break: break-all; max-width: 10rem; }
        .inv-qr small { display: block; font-size: .68rem; color: #4a4a45; margin-top: .15rem; }
        @media (max-width: 680px) {
            .inv { padding: 1.5rem 1.25rem; }
            .inv-top, .inv-parties, .inv-sum, .inv-foot { grid-template-columns: 1fr; }
            .inv-kind { text-align: left; }
            .inv-table thead { display: none; }
            .inv-table tr { display: grid; grid-template-columns: 1fr auto; padding: .6rem 0; border-bottom: 1px solid #e3e2dc; }
            .inv-table td { border: 0; padding: .15rem 0; }
            .inv-table td.lp, .inv-table td.hide-sm { display: none; }
        }
        @media print {
            @page { margin: 12mm; }
            body.inv-body { background: #fff; }
            .inv { box-shadow: none; margin: 0; padding: 0; max-width: none; }
            .inv-toolbar { display: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="inv-body">
<p class="inv-toolbar"><button type="button" class="btn" onclick="window.print()">Drukuj lub zapisz jako PDF</button></p>
<main id="main" class="inv">
    <header class="inv-top">
        <p class="inv-brand">{{ $seller['name'] }}
            <small>{{ $seller['address'] }}@if ($seller['nip'])<br>NIP {{ $seller['nip'] }}@endif @if (config('hub.contact_email'))<br>{{ config('hub.contact_email') }}@endif</small></p>
        <div class="inv-kind">
            <p>{{ $isInvoice ? 'Faktura' : 'Faktura proforma' }}</p>
            <h1>{{ $number }}</h1>
            <span class="inv-pill {{ $paid ? 'paid' : 'due' }}">{{ $paid ? 'Zapłacono' : 'Do zapłaty' }}</span>
        </div>
    </header>

    <div class="inv-accent" aria-hidden="true"></div>

    <dl class="inv-meta">
        <div><dt>Data wystawienia</dt><dd>{{ $issued->format('d.m.Y') }}</dd></div>
        @if ($isInvoice)<div><dt>Data sprzedaży</dt><dd>{{ ($order->paid_at ?? $issued)->format('d.m.Y') }}</dd></div>@endif
        @if ($seller['place'])<div><dt>Miejsce wystawienia</dt><dd>{{ $seller['place'] }}</dd></div>@endif
        @if (! $paid && $order->due_on)<div><dt>Termin płatności</dt><dd>{{ $order->due_on->format('d.m.Y') }}</dd></div>@endif
        <div><dt>Zamówienie</dt><dd>{{ $order->number }}</dd></div>
    </dl>

    <div class="inv-parties">
        <section aria-labelledby="inv-seller">
            <h2 id="inv-seller">Sprzedawca</h2>
            <p><strong>{{ $seller['name'] }}</strong><br>{{ $seller['address'] }}@if ($seller['nip'])<br>NIP: {{ $seller['nip'] }}@endif</p>
        </section>
        <section aria-labelledby="inv-buyer">
            <h2 id="inv-buyer">Nabywca</h2>
            <p><strong>{{ $customer->name }}</strong>@if ($customer->address)<br>{!! nl2br(e($customer->address)) !!}@endif
                @if ($customer->nip)<br>NIP: {{ $customer->nip }}@endif</p>
        </section>
    </div>

    <table class="inv-table">
        <caption class="sr-only">Pozycje {{ $isInvoice ? 'faktury' : 'proformy' }}</caption>
        <thead>
            <tr><th scope="col">Lp.</th><th scope="col">Nazwa</th><th scope="col" class="num">Ilość</th><th scope="col" class="num">Cena netto</th>
                <th scope="col" class="num">Wartość netto</th><th scope="col" class="num">VAT</th><th scope="col" class="num">Wartość brutto</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td class="lp">{{ $loop->iteration }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="num hide-sm">{{ $item->quantity }} szt.</td>
                    <td class="num hide-sm">{{ $m($item->unit_net) }}</td>
                    <td class="num hide-sm">{{ $m($item->netTotal()) }}</td>
                    <td class="num hide-sm">{{ \App\Hub\Invoicing::rateLabel($item->vat_rate) }}</td>
                    <td class="num"><strong>{{ $m($item->grossTotal()) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="inv-sum">
        <table class="inv-vat">
            <caption>Podsumowanie VAT</caption>
            <thead><tr><th scope="col">Stawka</th><th scope="col">Netto</th><th scope="col">VAT</th><th scope="col">Brutto</th></tr></thead>
            <tbody>
                @foreach (\App\Hub\Invoicing::vatSummary($order) as $rate => [$net, $vat, $gross])
                    <tr><td>{{ \App\Hub\Invoicing::rateLabel($rate) }}</td><td>{{ $m($net) }}</td><td>{{ $m($vat) }}</td><td>{{ $m($gross) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="inv-total">
            <dl>
                <dt>Netto</dt><dd>{{ $m($order->total_net) }}</dd>
                <dt>VAT</dt><dd>{{ $m($order->total_gross - $order->total_net) }}</dd>
                <dt class="grand">{{ $paid ? 'Zapłacono' : 'Do zapłaty' }}</dt><dd class="grand">{{ $m($order->total_gross) }}</dd>
            </dl>
            @if ($paid && $order->paid_at)<p>{{ $order->paid_at->format('d.m.Y') }}, {{ \App\Models\Order::METHODS[$order->payment_method] ?? $order->payment_method }}</p>@endif
        </div>
    </div>

    @unless ($paid)
        <dl class="inv-pay">
            @if (config('hub.bank.account'))<div><dt>Numer konta</dt><dd>{{ config('hub.bank.account') }}@if (config('hub.bank.recipient'))<br>{{ config('hub.bank.recipient') }}@endif</dd></div>@endif
            <div><dt>Tytuł przelewu</dt><dd>{{ $order->number }}</dd></div>
            <div><dt>Płatność online</dt><dd>{{ $order->payUrl() }}</dd></div>
        </dl>
    @endunless

    <footer class="inv-foot">
        <div>
            @if ($seller['vat_note'])<p>{{ $seller['vat_note'] }}</p>@endif
            @unless ($isInvoice)<p>Faktura proforma nie jest fakturą VAT. Fakturę wystawimy po zaksięgowaniu wpłaty.</p>@endunless
            @if ($order->site)<p>Dotyczy witryny {{ $order->site->domain }}.</p>@elseif ($order->service)<p>Dotyczy usługi {{ $order->service->label() }}.</p>@endif
            @if ($order->ksef_number)<p>Faktura wystawiona w Krajowym Systemie e-Faktur, numer KSeF: {{ $order->ksef_number }}.</p>@endif
        </div>
        @if ($ksefUrl)
            <div class="inv-qr">
                <a href="{{ $ksefUrl }}" aria-label="Sprawdź fakturę w KSeF (kod QR)">{!! \App\Hub\Ksef\Ksef::qrSvg($ksefUrl) !!}</a>
                <span>{{ $order->ksef_number ?: 'OFFLINE' }}</span>
                @if ($order->ksef_env !== 'prod')<small>środowisko {{ \App\Hub\Ksef\Ksef::ENVS[$order->ksef_env]['label'] }}</small>@endif
            </div>
        @endif
    </footer>
</main>
</body>
</html>
