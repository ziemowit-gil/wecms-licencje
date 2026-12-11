<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') — SektorCMS: licencje i płatności</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css').'?v='.filemtime(public_path('css/panel.css')) }}">
</head>
<body class="{{ auth()->check() ? 'has-sidebar' : '' }}">
    <a class="skip-link" href="#main">Przejdź do treści</a>

    @auth
        @php
            $navGroups = [
                'Przegląd' => [
                    ['dashboard', 'Pulpit', 'dashboard', 'M3 12l9-8 9 8v8a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z'],
                ],
                'Klienci i witryny' => [
                    ['sites.index', 'Witryny', ['sites.*', 'subscriptions.*'], 'M3 5h18v14H3zM3 9h18'],
                    ['customers.index', 'Klienci', 'customers.*', 'M8 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a6 6 0 0 1 12 0M17 11a3 3 0 1 0 0-6M22 21a5 5 0 0 0-5-5'],
                    ['services.index', 'Usługi dodatkowe', 'services.*', 'M4 15a4 4 0 0 1 1-7.9A6 6 0 0 1 16.6 6 4.5 4.5 0 0 1 18 15z'],
                    ['tickets.index', 'Helpdesk', 'tickets.*', 'M4 13a8 8 0 0 1 16 0v4a2 2 0 0 1-2 2h-2v-6h4M4 13v4a2 2 0 0 0 2 2h2v-6H4'],
                    ['campaigns.index', 'Korespondencja', 'campaigns.*', 'M4 4h16v12H5.2L4 17.2zM8 8h8M8 12h5'],
                    ['mail-templates.index', 'Szablony maili', 'mail-templates.*', 'M3 5h18v14H3zM3 6l9 7 9-7'],
                ],
                'Sprzedaż' => [
                    ['orders.index', 'Płatności', 'orders.*', 'M3 6h18v12H3zM3 10h18M7 15h4'],
                    ['products.index', 'Cennik', 'products.*', 'M20 12l-8 8-9-9V3h8zM7.5 7.5h.01'],
                ],
                'Licencje' => [
                    ['licenses.index', 'Klucze SektorCMS', 'licenses.*', 'M15 7a4 4 0 1 1-3.9 5H3v3h3v3h3v-3h2.1A4 4 0 0 1 15 7z'],
                    ['settings', 'Ustawienia', 'settings', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3 15.1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 9 4.6V4a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z'],
                ],
            ];
        @endphp
        <aside class="sidebar">
            <a class="logo" href="{{ route('dashboard') }}"><span class="logo-mark" aria-hidden="true">S</span><span>SektorCMS<small>licencje i płatności</small></span></a>
            <details class="nav-toggle" open>
                <summary>Menu</summary>
                <nav aria-label="Menu główne">
                    @foreach ($navGroups as $groupLabel => $links)
                        <p class="nav-group" id="nav-g-{{ $loop->index }}">{{ $groupLabel }}</p>
                        <ul aria-labelledby="nav-g-{{ $loop->index }}">
                            @foreach ($links as [$route, $label, $pattern, $icon])
                                <li><a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="{{ $icon }}"/></svg>{{ $label }}</a></li>
                            @endforeach
                        </ul>
                    @endforeach
                </nav>
                <div class="sidebar-user">
                    <span class="user-name">{{ auth()->user()->name }}</span>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="link">Wyloguj</button>
                    </form>
                </div>
            </details>
        </aside>
    @endauth

    <main id="main" tabindex="-1">
        @if (session('status'))
            <div class="alert ok" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert error" role="alert">
                Popraw {{ $errors->count() === 1 ? 'błąd' : 'błędy' }} w formularzu:
                <ul>
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
    <script>
    // Na szerokim ekranie menu boczne zawsze rozwinięte; zwijane tylko na telefonie.
    (function () {
        var d = document.querySelector('.nav-toggle'); if (!d) return;
        var mq = window.matchMedia('(max-width: 899px)');
        function sync() { d.open = !mq.matches; } sync(); mq.addEventListener('change', sync);
    })();
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });
    </script>
    @stack('scripts')
</body>
</html>
