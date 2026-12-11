<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Token dla bezpłatnej wersji SektorCMS</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/panel.css').'?v='.filemtime(public_path('css/panel.css')) }}">
</head>
<body>
<main id="main" class="pay">
    <h1>Token dla bezpłatnej wersji SektorCMS</h1>

    @if ($token)
        <div class="alert ok" role="status">
            <p>Gotowe. Token witryny <strong>{{ $domain }}</strong> (pokazujemy go tylko raz — skopiuj i zachowaj):</p>
            <p class="key-box" id="free-token">{{ $token }}</p>
        </div>
        <h2>Jak połączyć stronę</h2>
        <ol>
            <li>Zaloguj się do panelu SektorCMS jako administrator.</li>
            <li>Otwórz <strong>System → Licencje i płatności</strong>, wklej token i wybierz <strong>Połącz</strong>.</li>
            <li>Albo dopisz go do pliku <code>.env</code> instalacji: <code>WECMS_HUB_TOKEN=…</code></li>
        </ol>
        <p>Po połączeniu w panelu zobaczysz stan usług, a jeśli zechcesz — zamówisz wersję płatną albo moduły.</p>
    @else
        <p>Bezpłatna wersja SektorCMS działa bez klucza licencji. Token łączy Twoją instalację z usługą SektorCMS:
            w panelu zobaczysz dostępne moduły i usługi, a jeśli zechcesz — zamówisz wersję płatną albo moduł bez kontaktu mailowego.</p>

        @if ($errors->any())
            <div class="alert error" role="alert">Popraw zaznaczone pola.</div>
        @endif

        <form method="post" action="{{ route('free-token.store') }}" class="card" novalidate>
            @csrf
            @include('partials.field', ['name' => 'organization', 'label' => 'Nazwa organizacji', 'required' => true, 'autocomplete' => 'organization'])
            @include('partials.field', ['name' => 'email', 'label' => 'E-mail kontaktowy', 'type' => 'email', 'required' => true, 'autocomplete' => 'email',
                'hint' => 'Napiszemy tylko w sprawie tej instalacji (np. o aktualizacjach bezpieczeństwa).'])
            @include('partials.field', ['name' => 'domain', 'label' => 'Adres strony', 'required' => true, 'autocomplete' => 'url',
                'hint' => 'Sama domena, np. fundacja.org.pl.'])

            <div class="hp" aria-hidden="true">
                <label for="f-website">Nie wypełniaj tego pola</label>
                <input id="f-website" type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            <ul class="checks">
                <li>
                    <input id="f-consent" type="checkbox" name="consent" value="1" @checked(old('consent'))
                        @error('consent') aria-invalid="true" aria-describedby="f-consent-error" @enderror>
                    <label for="f-consent">Zgadzam się na zapisanie nazwy organizacji, adresu e-mail i domeny w rejestrze instalacji SektorCMS.</label>
                    @error('consent')<span id="f-consent-error" class="error-text">{{ $message }}</span>@enderror
                </li>
            </ul>

            <div class="actions">
                <button type="submit" class="btn">Wygeneruj token</button>
            </div>
        </form>
        @if (config('hub.contact_email'))
            <p class="muted">Pytania: <a href="mailto:{{ config('hub.contact_email') }}">{{ config('hub.contact_email') }}</a></p>
        @endif
    @endif
</main>
</body>
</html>
