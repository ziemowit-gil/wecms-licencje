@php
    $report = $site->last_report ?? [];
    $m = fn (?int $g) => $g === null ? 'do ustalenia' : \App\Hub\Money::format($g);
    $known = [
        'donations_module' => 'Darowizny', 'support' => 'Wsparcie', 'contact' => 'Kontakt', 'wecms_hub' => 'Licencje i płatności (weCMS)',
        'reports' => 'Sprawozdania', 'technical_pages' => 'Strony techniczne', 'bip' => 'BIP', 'newsletter' => 'Newsletter', 'shop' => 'Sklep',
        'blog' => 'Blog', 'podcasts' => 'Podcasty', 'events' => 'Wydarzenia', 'projects' => 'Projekty',
    ];
    $moduleNames = collect($report['modules'] ?? [])->map(fn ($key) => $report['module_names'][$key] ?? $known[$key] ?? \Illuminate\Support\Str::headline($key));
    $subs = $site->subscriptions->whereNull('cancelled_at')->sortBy('product.sort');
    $yearNet = 0; $yearGross = 0; $unknown = false;
    foreach ($subs as $s) {
        if (! $s->isValid() || ! $s->product->isRecurring()) { continue; }
        $price = $s->unitPrice();
        if ($price === null) { $unknown = true; continue; }
        $mult = $s->product->period === 'month' ? 12 : 1;
        $yearNet += $price * $mult;
        $yearGross += (int) round($price * $mult * (100 + $s->product->vat_rate) / 100);
    }
    $demoUrl = \App\Hub\AdminLogin::baseUrl($site);
    $toggle = fn (array $q) => route('sites.summary', array_merge(['site' => $site->id, 'ceny' => $prices ? 1 : 0, 'dostep' => $access ? 1 : 0], $q));
@endphp
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Zestawienie — {{ $site->domain }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}">
    <style>
        body.sum-body { background: #eceae4; color: #1d1d1a; font-family: Montserrat, system-ui, sans-serif; margin: 0; }
        .sum-toolbar { max-width: 56rem; margin: 1.5rem auto 0; padding: 0 1rem; display: flex; flex-wrap: wrap; gap: .75rem; justify-content: flex-end; align-items: center; }
        .sum-toolbar a { font-weight: 600; }
        .sum { max-width: 56rem; margin: 1rem auto 2rem; background: #fff; padding: 3rem 3.25rem 2.5rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .sum-top { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1rem; align-items: start; }
        .sum-top p { margin: 0; font-size: .78rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #1559d6; }
        .sum-top h1 { margin: .2rem 0 0; font-size: 1.9rem; font-weight: 800; line-height: 1.15; word-break: break-word; }
        .sum-top .date { text-align: right; font-size: .9rem; color: #4a4a45; }
        .sum-accent { height: 6px; background: linear-gradient(90deg, #1559d6 0 70%, #ea8f00 70% 100%); margin: 1.75rem 0 2rem; border-radius: 3px; }
        .sum h2 { font-size: .8rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #1559d6; margin: 2.25rem 0 .75rem; }
        .sum-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: .75rem; margin: 0; }
        .sum-grid div { background: #f6f6f3; padding: .75rem 1rem; border-radius: 6px; }
        .sum-grid dt { font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #4a4a45; }
        .sum-grid dd { margin: .2rem 0 0; font-weight: 700; word-break: break-word; }
        .sum-modules { display: flex; flex-wrap: wrap; gap: .5rem; list-style: none; padding: 0; margin: 0; }
        .sum-modules li { background: #e8f0ff; color: #0f45a8; padding: .35rem .8rem; border-radius: 999px; font-weight: 700; font-size: .88rem; }
        .sum-table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        .sum-table th { background: #1d1d1a; color: #fff; font-size: .75rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; padding: .65rem .75rem; text-align: left; }
        .sum-table th:first-child { border-radius: 6px 0 0 6px; }
        .sum-table th:last-child { border-radius: 0 6px 6px 0; }
        .sum-table td { padding: .8rem .75rem; border-bottom: 1px solid #e3e2dc; vertical-align: top; }
        .sum-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .sum-table small { display: block; color: #4a4a45; }
        .sum-total { margin: 1.25rem 0 0 auto; max-width: 22rem; background: #1559d6; color: #fff; border-radius: 8px; padding: 1rem 1.25rem; }
        .sum-total dl { display: grid; grid-template-columns: 1fr auto; gap: .25rem 1rem; margin: 0; font-variant-numeric: tabular-nums; }
        .sum-total dd { margin: 0; text-align: right; font-weight: 700; }
        .sum-total p { margin: .5rem 0 0; font-size: .82rem; }
        .sum-access { background: #fff3df; border-radius: 8px; padding: 1.25rem 1.5rem; }
        .sum-access p { margin: .4rem 0 0; color: #7a4a00; font-size: .88rem; }
        .sum-access code { font-size: 1rem; background: #fff; padding: .1rem .4rem; border-radius: 4px; }
        .sum-foot { margin-top: 2.5rem; padding-top: 1.25rem; border-top: 1px solid #e3e2dc; font-size: .82rem; color: #4a4a45; }
        @media (max-width: 680px) { .sum { padding: 1.5rem 1.25rem; } .sum-top .date { text-align: left; } }
        @media print {
            @page { margin: 12mm; }
            body.sum-body { background: #fff; }
            .sum { box-shadow: none; margin: 0; padding: 0; max-width: none; }
            .sum-toolbar { display: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="sum-body">
<nav class="sum-toolbar" aria-label="Opcje zestawienia">
    <a href="{{ $toggle(['ceny' => $prices ? 0 : 1]) }}">{{ $prices ? 'Bez cen' : 'Z cenami' }}</a>
    @if ($site->demo_login)<a href="{{ $toggle(['dostep' => $access ? 0 : 1]) }}">{{ $access ? 'Bez danych logowania' : 'Z danymi logowania' }}</a>@endif
    <a href="{{ route('sites.show', $site) }}#demo-h">Zmień dane wersji demo</a>
    <button type="button" class="btn" onclick="window.print()">Drukuj lub zapisz jako PDF</button>
</nav>
<main id="main" class="sum">
    <header class="sum-top">
        <div>
            <p>Zestawienie witryny weCMS</p>
            <h1>{{ $site->name }}</h1>
        </div>
        <div class="date">{{ $site->domain }}<br>stan na {{ now()->format('d.m.Y') }}</div>
    </header>
    <div class="sum-accent" aria-hidden="true"></div>

    <h2>Witryna</h2>
    <dl class="sum-grid">
        <div><dt>Adres</dt><dd>{{ $demoUrl }}</dd></div>
        <div><dt>Organizacja</dt><dd>{{ $site->customer->name }}</dd></div>
        <div><dt>Hosting</dt><dd>{{ $site->hostingLabel() }}@if ($site->server) ({{ $site->server }})@endif</dd></div>
        @if (! empty($report['site_name']))<div><dt>Nazwa w CMS</dt><dd>{{ $report['site_name'] }}</dd></div>@endif
        @if ($site->path)<div><dt>Katalog</dt><dd>{{ $site->path }}</dd></div>@endif
    </dl>

    <h2>Ustawienia instalacji</h2>
    @if ($report)
        <dl class="sum-grid">
            <div><dt>Wersja weCMS</dt><dd>{{ $report['cms_version'] ?? '—' }}</dd></div>
            <div><dt>Wersja</dt><dd>{{ ($report['edition'] ?? '') === 'pro' ? 'płatna (pełna)' : 'darmowa' }}</dd></div>
            <div><dt>Szablon</dt><dd>{{ $report['template'] ?? '—' }}</dd></div>
            <div><dt>PHP / Laravel</dt><dd>{{ $report['php'] ?? '—' }} / {{ $report['laravel'] ?? '—' }}</dd></div>
            <div><dt>BIP podmiotu</dt><dd>{{ $site->bip_enabled ? 'uruchomiony' : 'nieaktywny' }}</dd></div>
            <div><dt>Wersja demo</dt><dd>{{ $site->demo_login ? ($site->demo_enabled ? 'z logowaniem' : 'bez logowania') : '—' }}</dd></div>
            @if (! empty($report['branch']))<div><dt>Gałąź</dt><dd>{{ $report['branch'] }}</dd></div>@endif
            <div><dt>Ostatni kontakt</dt><dd>{{ $site->last_seen_at?->format('d.m.Y H:i') ?? '—' }}</dd></div>
        </dl>
    @else
        <p>CMS nie przesłał jeszcze raportu (połącz instalację tokenem witryny).</p>
    @endif

    <h2>Moduły włączone w CMS</h2>
    @if ($moduleNames->isNotEmpty())
        <ul class="sum-modules">@foreach ($moduleNames as $name)<li>{{ $name }}</li>@endforeach</ul>
    @else
        <p>Brak danych.</p>
    @endif

    <h2>Usługi i licencje</h2>
    @if ($subs->isEmpty())
        <p>Witryna nie ma usług.</p>
    @else
        <table class="sum-table">
            <caption class="sr-only">Usługi i licencje witryny{{ $prices ? ' z cenami' : '' }}</caption>
            <thead><tr><th scope="col">Usługa</th><th scope="col">Ważna</th><th scope="col">Stan</th>
                @if ($prices)<th scope="col" class="num">Netto</th><th scope="col" class="num">Brutto</th>@endif</tr></thead>
            <tbody>
                @foreach ($subs as $sub)
                    @php($price = $sub->unitPrice())
                    <tr>
                        <td><strong>{{ $sub->product->name }}</strong><small>{{ $sub->product->typeLabel() }}</small></td>
                        <td>{{ $sub->starts_on->format('d.m.Y') }} – {{ $sub->expires_on?->format('d.m.Y') ?? 'bezterminowo' }}</td>
                        <td>{{ $sub->statusLabel() }}</td>
                        @if ($prices)
                            <td class="num">{{ $m($price) }}@if ($price !== null && $sub->product->isRecurring())<small>/ {{ $sub->product->periodLabel() }}</small>@endif</td>
                            <td class="num">{{ $price === null ? '—' : $m((int) round($price * (100 + $sub->product->vat_rate) / 100)) }}<small>VAT {{ \App\Hub\Invoicing::rateLabel($sub->product->vat_rate) }}</small></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($prices && ($yearNet > 0 || $unknown))
            <div class="sum-total">
                <dl>
                    <dt>Rocznie netto</dt><dd>{{ $m($yearNet) }}</dd>
                    <dt>Rocznie brutto</dt><dd>{{ $m($yearGross) }}</dd>
                </dl>
                <p>Usługi aktywne, w przeliczeniu na rok.@if ($unknown) Część cen do ustalenia.@endif</p>
            </div>
        @endif
    @endif

    @if ($access && $site->demo_login)
        <h2>Dostęp do wersji demo</h2>
        <div class="sum-access">
            <dl class="sum-grid">
                <div><dt>Adres</dt><dd>{{ $demoUrl }}</dd></div>
                <div><dt>Login</dt><dd><code>{{ $site->demo_login }}</code></dd></div>
                <div><dt>Hasło</dt><dd><code>{{ $site->demo_password }}</code></dd></div>
            </dl>
            <p>{{ $site->demo_enabled ? 'Na stronie „To jest wersja demo” wpisz login i hasło.' : 'Logowanie do wersji demo jest teraz wyłączone.' }}
                Dane można zmienić w panelu usługi (witryna → Wersja demo).</p>
        </div>
    @endif

    <p class="sum-foot">Zestawienie z usługi weCMS: licencje i płatności ({{ parse_url(config('app.url'), PHP_URL_HOST) }}), {{ now()->format('d.m.Y H:i') }}.</p>
</main>
</body>
</html>
