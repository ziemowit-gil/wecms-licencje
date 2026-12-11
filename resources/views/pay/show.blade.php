<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Płatność {{ $order->number }} — SektorCMS</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css').'?v='.filemtime(public_path('css/panel.css')) }}">
</head>
<body>
<main id="main" class="pay">
    <h1>Płatność {{ $order->number }}</h1>
    <p>{{ $order->customer->name }}@if ($order->ownerLabel()) — {{ $order->ownerLabel() }}@endif</p>

    @if (session('error'))<div class="alert error" role="alert">{{ session('error') }}</div>@endif

    @if ($order->status === 'paid')
        <div class="alert ok" role="status">Zamówienie jest opłacone{{ $order->paid_at ? ' ('.$order->paid_at->format('d.m.Y').')' : '' }}. Dziękujemy! Licencje odświeżą się w CMS przy najbliższej synchronizacji.</div>
    @elseif ($order->status === 'cancelled')
        <div class="alert warn" role="status">To zamówienie zostało anulowane.</div>
    @elseif ($returned)
        <div class="alert ok" role="status">Dziękujemy. Czekamy na potwierdzenie wpłaty z Przelewy24 — zwykle trwa to kilka minut. Możesz zamknąć tę stronę.</div>
    @endif

    <div class="table-wrap">
        <table>
            <caption>Pozycje zamówienia</caption>
            <thead><tr><th scope="col">Opis</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">Brutto</th></tr></thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr><td>{{ $item->description }}</td><td class="num-cell">{{ \App\Hub\Money::format($item->netTotal()) }}</td><td class="num-cell">{{ \App\Hub\Money::format($item->grossTotal()) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (\App\Hub\Invoicing::sellerConfigured() || $order->invoice_pdf_url)
        <p>
            @if (\App\Hub\Invoicing::sellerConfigured() && $order->status !== 'cancelled')<a href="{{ route('pay.document', [$order->pay_token, 'proforma']) }}">Faktura proforma (do druku lub PDF)</a>@endif
            @if (\App\Hub\Invoicing::hasInvoice($order)) · <a href="{{ route('pay.document', [$order->pay_token, 'faktura']) }}">Faktura {{ $order->invoice_number }}</a>@endif
        </p>
    @endif
    <p>Do zapłaty: <span class="total">{{ $order->grossLabel() }}</span>
        @if ($order->status === 'pending' && $order->due_on)<br><span class="muted">Termin: {{ $order->due_on->format('d.m.Y') }}</span>@endif</p>

    @if ($order->status === 'pending')
        <div class="two-col">
            @if ($p24)
                <form method="post" action="{{ route('pay.online', $order->pay_token) }}" class="card">
                    @csrf
                    <h2 style="margin-top:0">Płatność online</h2>
                    <p class="muted">Szybki przelew, BLIK lub karta przez Przelewy24.</p>
                    <button type="submit" class="btn">Zapłać {{ $order->grossLabel() }}</button>
                </form>
            @endif
            <div class="card">
                <h2 style="margin-top:0">Przelew tradycyjny</h2>
                @if (config('hub.bank.account'))
                    <dl class="details">
                        <dt>Odbiorca</dt><dd>{{ config('hub.bank.recipient') }}@if (config('hub.bank.address'))<br>{{ config('hub.bank.address') }}@endif</dd>
                        <dt>Konto</dt><dd>{{ config('hub.bank.account') }}</dd>
                        <dt>Tytuł</dt><dd>{{ $order->number }}</dd>
                        <dt>Kwota</dt><dd>{{ $order->grossLabel() }}</dd>
                    </dl>
                @else
                    <p>Dane do przelewu prześlemy e-mailem razem z fakturą. W tytule podaj <strong>{{ $order->number }}</strong>.</p>
                @endif
            </div>
        </div>
    @endif

    @if (config('hub.contact_email'))
        <p class="muted" style="margin-top:2rem">Pytania: <a href="mailto:{{ config('hub.contact_email') }}">{{ config('hub.contact_email') }}</a></p>
    @endif
</main>
</body>
</html>
